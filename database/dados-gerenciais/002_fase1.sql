-- =============================================================================
-- Dados Gerenciais Unyflex Digital — Fase 1 (coleta e ficha do município)
-- Rodar À MÃO no MySQL 8, DEPOIS do 001_fase0.sql. Idempotente: CREATE TABLE IF NOT EXISTS.
-- Não altera nenhuma tabela legada nem as forn_*.
-- Valores em DECIMAL(16,2) (até R$ 99 trilhões); quantidades e unitários em DECIMAL(18,4).
-- =============================================================================

-- Órgãos públicos encontrados nas contratações (prefeitura, câmara, autarquias, fundos, RPPS, consórcios).
-- Só esfera municipal (esferaId = M) é gravada: unidades estaduais/federais situadas no município
-- (ex.: campus de universidade federal) ficam fora (config dados_gerenciais.pncp.esferas).
-- tipo: inferido pelo nome na criação; tipo_manual = 1 quando editado (nunca é sobrescrito).
CREATE TABLE IF NOT EXISTS `dg_orgaos` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cnpj`          CHAR(14)        NOT NULL,
  `razao_social`  VARCHAR(255)    NULL,
  `esfera`        VARCHAR(2)      NULL,
  `poder`         VARCHAR(2)      NULL,
  `codigo_ibge`   CHAR(7)         NULL,
  `tipo`          ENUM('prefeitura','camara','autarquia','fundo','consorcio','rpps','outro') NOT NULL DEFAULT 'outro',
  `tipo_manual`   TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP       NULL,
  `updated_at`    TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_orgaos_cnpj_unique` (`cnpj`),
  KEY `dg_orgaos_codigo_ibge_index` (`codigo_ibge`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fornecedores PJ (CNPJ com DV válido). Pessoa física e estrangeiro NUNCA entram aqui (LGPD).
CREATE TABLE IF NOT EXISTS `dg_fornecedores` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cnpj`                CHAR(14)        NOT NULL,
  `razao_social`        VARCHAR(255)    NULL,
  `porte`               VARCHAR(60)     NULL,
  `natureza_juridica`   VARCHAR(160)    NULL,
  `uf`                  CHAR(2)         NULL,
  `municipio`           VARCHAR(120)    NULL,
  `cnae_principal`      VARCHAR(10)     NULL COMMENT 'Fase 2',
  `marcado_concorrente` TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`          TIMESTAMP       NULL,
  `updated_at`          TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_fornecedores_cnpj_unique` (`cnpj`),
  KEY `dg_fornecedores_concorrente_index` (`marcado_concorrente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Coleta = um município + um ano.
--   status: na_fila (aguardando a anterior do mesmo grupo) → pendente → em_andamento → concluida | erro
--   etapa:  contratacoes → contratos → classificacao
--   modo:   completa (todos os órgãos na etapa de contratos) | rapida (só órgãos com capacitação no ano)
--   cursor: {"etapa","mes","modalidade","pagina","orgao","orgao_mes","orgao_pagina"} — de onde retomar
--   grupo:  UUID do lote "todos os clientes do ano" (processado em sequência por posicao_fila)
CREATE TABLE IF NOT EXISTS `dg_coletas` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`         BIGINT UNSIGNED NULL,
  `execucao_id`        BIGINT UNSIGNED NULL,
  `codigo_ibge`        CHAR(7)         NOT NULL,
  `ano`                SMALLINT UNSIGNED NOT NULL,
  `modo`               ENUM('completa','rapida') NOT NULL DEFAULT 'completa',
  `status`             ENUM('na_fila','pendente','em_andamento','concluida','erro') NOT NULL DEFAULT 'pendente',
  `etapa`              ENUM('contratacoes','contratos','classificacao') NOT NULL DEFAULT 'contratacoes',
  `cursor`             JSON            NULL,
  `grupo`              CHAR(36)        NULL,
  `posicao_fila`       INT UNSIGNED    NULL,
  `erro_mensagem`      VARCHAR(1000)   NULL,
  `total_contratacoes` INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_contratos`    INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_orgaos`       INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_lotes`        INT UNSIGNED    NOT NULL DEFAULT 0,
  `contadores`         JSON            NULL COMMENT 'descartes (PF, fora da esfera, CNPJ inválido...)',
  `iniciada_em`        TIMESTAMP       NULL,
  `concluida_em`       TIMESTAMP       NULL,
  `lote_recebido_em`   TIMESTAMP       NULL,
  `created_at`         TIMESTAMP       NULL,
  `updated_at`         TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `dg_coletas_municipio_ano_index` (`codigo_ibge`, `ano`),
  KEY `dg_coletas_status_index` (`status`),
  KEY `dg_coletas_grupo_index` (`grupo`, `posicao_fila`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contratações (compras) publicadas no PNCP. Upsert por numero_controle_pncp.
--   ano = ano da PUBLICAÇÃO no PNCP (referência dos totais; decisão 12.1).
--   categoria_origem: amparo | regra | proprio | ia (Fase 2) | manual | padrao (nenhuma regra casou → outros)
--   manual NUNCA é sobrescrita por reprocessamento/reaplicação.
CREATE TABLE IF NOT EXISTS `dg_contratacoes` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `numero_controle_pncp`    VARCHAR(60)     NOT NULL,
  `coleta_id`               BIGINT UNSIGNED NULL COMMENT 'última coleta que gravou',
  `orgao_id`                BIGINT UNSIGNED NULL,
  `codigo_ibge`             CHAR(7)         NOT NULL,
  `ano`                     SMALLINT UNSIGNED NOT NULL,
  `ano_compra`              SMALLINT UNSIGNED NULL,
  `sequencial_compra`       INT UNSIGNED    NULL,
  `modalidade_id`           TINYINT UNSIGNED NULL,
  `objeto`                  TEXT            NULL,
  `informacao_complementar` TEXT            NULL,
  `amparo_legal_codigo`     INT UNSIGNED    NULL,
  `amparo_legal_nome`       VARCHAR(255)    NULL,
  `valor_estimado`          DECIMAL(16,2)   NULL,
  `valor_homologado`        DECIMAL(16,2)   NULL,
  `data_publicacao`         DATETIME        NULL,
  `situacao`                VARCHAR(80)     NULL,
  `categoria`               ENUM('capacitacao','consultoria','outros') NOT NULL DEFAULT 'outros',
  `categoria_origem`        ENUM('amparo','regra','proprio','ia','manual','padrao') NOT NULL DEFAULT 'padrao',
  `categoria_confianca`     DECIMAL(3,2)    NULL,
  `categoria_motivo`        VARCHAR(255)    NULL,
  `revisado_por`            BIGINT UNSIGNED NULL,
  `revisado_em`             TIMESTAMP       NULL,
  `vinculo_interno`         VARCHAR(190)    NULL,
  `observacao_interna`      TEXT            NULL,
  `payload`                 JSON            NULL,
  `created_at`              TIMESTAMP       NULL,
  `updated_at`              TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_contratacoes_numero_unique` (`numero_controle_pncp`),
  KEY `dg_contratacoes_municipio_ano_index` (`codigo_ibge`, `ano`),
  KEY `dg_contratacoes_ano_categoria_index` (`ano`, `categoria`),
  KEY `dg_contratacoes_orgao_index` (`orgao_id`),
  KEY `dg_contratacoes_coleta_index` (`coleta_id`),
  KEY `dg_contratacoes_modalidade_index` (`modalidade_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dg_contratacao_itens` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contratacao_id`          BIGINT UNSIGNED NOT NULL,
  `numero_item`             INT UNSIGNED    NOT NULL,
  `descricao`               TEXT            NULL,
  `material_ou_servico`     CHAR(1)         NULL,
  `quantidade`              DECIMAL(18,4)   NULL,
  `unidade_medida`          VARCHAR(40)     NULL,
  `valor_unitario_estimado` DECIMAL(18,4)   NULL,
  `valor_total`             DECIMAL(16,2)   NULL,
  `tem_resultado`           TINYINT(1)      NOT NULL DEFAULT 0,
  `situacao`                VARCHAR(80)     NULL,
  `created_at`              TIMESTAMP       NULL,
  `updated_at`              TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_itens_contratacao_numero_unique` (`contratacao_id`, `numero_item`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Resultados por item (fornecedor homologado). chave_fornecedor = chave técnica do unique:
--   "PJ:{fornecedor_id}" | "PF:{sequencialResultado}" | "PE:{sequencialResultado}".
--   PF/PE: fornecedor_id NULL, sem nome e sem CPF (LGPD) — só valor e tipo_pessoa.
CREATE TABLE IF NOT EXISTS `dg_resultados` (
  `id`                        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id`                   BIGINT UNSIGNED NOT NULL,
  `contratacao_id`            BIGINT UNSIGNED NOT NULL,
  `fornecedor_id`             BIGINT UNSIGNED NULL,
  `tipo_pessoa`               CHAR(2)         NOT NULL DEFAULT 'PJ',
  `chave_fornecedor`          VARCHAR(40)     NOT NULL,
  `quantidade_homologada`     DECIMAL(18,4)   NULL,
  `valor_unitario_homologado` DECIMAL(18,4)   NULL,
  `valor_total`               DECIMAL(16,2)   NULL,
  `data_resultado`            DATE            NULL,
  `situacao`                  VARCHAR(80)     NULL,
  `cancelado`                 TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`                TIMESTAMP       NULL,
  `updated_at`                TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_resultados_item_fornecedor_unique` (`item_id`, `chave_fornecedor`),
  KEY `dg_resultados_contratacao_index` (`contratacao_id`),
  KEY `dg_resultados_fornecedor_index` (`fornecedor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contratos e empenhos (/v1/contratos). Upsert por numero_controle_pncp.
--   contratacao_id: ligado pelo numeroControlePncpCompra quando a contratação está na base.
--   ano: herdado da contratação ligada; sem contratação ligada = ano da dataAssinatura (decisão 12.1).
--   categoria*: só usados quando NÃO há contratação ligada (a ligada herda a categoria da contratação).
CREATE TABLE IF NOT EXISTS `dg_contratos` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `numero_controle_pncp`   VARCHAR(60)     NOT NULL,
  `numero_controle_compra` VARCHAR(60)     NULL,
  `contratacao_id`         BIGINT UNSIGNED NULL,
  `coleta_id`              BIGINT UNSIGNED NULL COMMENT 'última coleta que gravou',
  `orgao_id`               BIGINT UNSIGNED NULL,
  `codigo_ibge`            CHAR(7)         NOT NULL,
  `ano`                    SMALLINT UNSIGNED NOT NULL,
  `fornecedor_id`          BIGINT UNSIGNED NULL,
  `tipo_pessoa`            CHAR(2)         NULL,
  `tipo_contrato_id`       SMALLINT UNSIGNED NULL,
  `tipo_contrato`          VARCHAR(80)     NULL,
  `numero_contrato`        VARCHAR(80)     NULL,
  `ano_contrato`           SMALLINT UNSIGNED NULL,
  `sequencial_contrato`    INT UNSIGNED    NULL,
  `objeto`                 TEXT            NULL,
  `valor_inicial`          DECIMAL(16,2)   NULL,
  `valor_global`           DECIMAL(16,2)   NULL,
  `data_assinatura`        DATE            NULL,
  `vigencia_inicio`        DATE            NULL,
  `vigencia_fim`           DATE            NULL,
  `data_publicacao`        DATETIME        NULL,
  `categoria`              ENUM('capacitacao','consultoria','outros') NOT NULL DEFAULT 'outros',
  `categoria_origem`       ENUM('amparo','regra','proprio','ia','manual','padrao','contratacao') NOT NULL DEFAULT 'padrao',
  `categoria_confianca`    DECIMAL(3,2)    NULL,
  `categoria_motivo`       VARCHAR(255)    NULL,
  `revisado_por`           BIGINT UNSIGNED NULL,
  `revisado_em`            TIMESTAMP       NULL,
  `payload`                JSON            NULL,
  `created_at`             TIMESTAMP       NULL,
  `updated_at`             TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_contratos_numero_unique` (`numero_controle_pncp`),
  KEY `dg_contratos_compra_index` (`numero_controle_compra`),
  KEY `dg_contratos_contratacao_index` (`contratacao_id`),
  KEY `dg_contratos_municipio_ano_index` (`codigo_ibge`, `ano`),
  KEY `dg_contratos_fornecedor_index` (`fornecedor_id`),
  KEY `dg_contratos_orgao_index` (`orgao_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Valor considerado (CONTEXTO §7.1): uma linha por contratação/contrato avulso × fornecedor.
-- Base de TODOS os totais. Recalculada por origem (apaga e regrava). fonte_valor = estimado fica FORA dos totais.
CREATE TABLE IF NOT EXISTS `dg_valores` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `origem_tipo`   ENUM('contratacao','contrato') NOT NULL,
  `origem_id`     BIGINT UNSIGNED NOT NULL,
  `codigo_ibge`   CHAR(7)         NOT NULL,
  `orgao_id`      BIGINT UNSIGNED NULL,
  `ano`           SMALLINT UNSIGNED NOT NULL,
  `fornecedor_id` BIGINT UNSIGNED NULL,
  `tipo_pessoa`   CHAR(2)         NULL,
  `categoria`     ENUM('capacitacao','consultoria','outros') NOT NULL,
  `valor`         DECIMAL(16,2)   NOT NULL DEFAULT 0,
  `fonte_valor`   ENUM('contrato','resultado','homologado','estimado') NOT NULL,
  `is_unyflex`    TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`    TIMESTAMP       NULL,
  `updated_at`    TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `dg_valores_municipio_ano_categoria_index` (`codigo_ibge`, `ano`, `categoria`),
  KEY `dg_valores_origem_index` (`origem_tipo`, `origem_id`),
  KEY `dg_valores_fornecedor_ano_index` (`fornecedor_id`, `ano`),
  KEY `dg_valores_ano_categoria_index` (`ano`, `categoria`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Resumo por município e ano (recalculado ao concluir a coleta, ao reclassificar e ao reaplicar regras).
--   total_unyflex = Unyflex em qualquer categoria; total_unyflex_capacitacao = base do % (decisão 12.3).
CREATE TABLE IF NOT EXISTS `dg_resumos_municipio_ano` (
  `id`                        BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo_ibge`               CHAR(7)         NOT NULL,
  `ano`                       SMALLINT UNSIGNED NOT NULL,
  `total_contratado`          DECIMAL(16,2)   NOT NULL DEFAULT 0,
  `total_capacitacao`         DECIMAL(16,2)   NOT NULL DEFAULT 0,
  `total_unyflex`             DECIMAL(16,2)   NOT NULL DEFAULT 0,
  `total_unyflex_capacitacao` DECIMAL(16,2)   NOT NULL DEFAULT 0,
  `qtd_contratacoes`          INT UNSIGNED    NOT NULL DEFAULT 0,
  `qtd_capacitacao`           INT UNSIGNED    NOT NULL DEFAULT 0,
  `qtd_contratos_avulsos`     INT UNSIGNED    NOT NULL DEFAULT 0,
  `qtd_sem_fornecedor`        INT UNSIGNED    NOT NULL DEFAULT 0,
  `qtd_so_estimado`           INT UNSIGNED    NOT NULL DEFAULT 0,
  `qtd_orgaos`                INT UNSIGNED    NOT NULL DEFAULT 0,
  `recalculado_em`            TIMESTAMP       NULL,
  `created_at`                TIMESTAMP       NULL,
  `updated_at`                TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_resumos_municipio_ano_unique` (`codigo_ibge`, `ano`),
  KEY `dg_resumos_ano_index` (`ano`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
