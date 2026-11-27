-- =============================================================================
-- Fornecedores Unyflex Digital — Fase 1 (coleta PNCP)
-- Rodar À MÃO, depois do 001_fase0.sql. Idempotente: CREATE TABLE IF NOT EXISTS.
-- Não altera nenhuma tabela legada. Sem FOREIGN KEY de propósito (padrão do projeto:
-- tabelas criadas à mão e reprocessamento idempotente; a integridade fica nos UNIQUE).
-- =============================================================================

-- Buscas no PNCP. Status: pendente → em_andamento → concluida | erro ("travada" é calculado).
-- Colunas além da especificação (aprovadas no plano):
--   modalidades    JSON  lista percorrida (a API exige modalidade; padrão 4,5,6,7,8)
--   progresso      JSON  {"<modalidade>": {"pagina": n, "total": n, "ok": bool}} — base do "retomar"
--   ultimo_lote_em        para detectar busca travada (> 30 min sem lote)
CREATE TABLE IF NOT EXISTS `forn_buscas` (
  `id`                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`               BIGINT UNSIGNED NULL,
  `fonte`                    VARCHAR(20)     NOT NULL DEFAULT 'pncp',
  `uf`                       CHAR(2)         NOT NULL,
  `codigo_ibge`              CHAR(7)         NULL,
  `municipio_nome`           VARCHAR(120)    NULL,
  `data_inicial`             DATE            NOT NULL,
  `data_final`               DATE            NOT NULL,
  `modalidade`               SMALLINT UNSIGNED NULL,
  `modalidades`              JSON            NULL,
  `progresso`                JSON            NULL,
  `status`                   ENUM('pendente','em_andamento','concluida','erro') NOT NULL DEFAULT 'pendente',
  `erro_mensagem`            TEXT            NULL,
  `ultima_pagina_processada` INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_paginas`            INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_contratacoes`       INT UNSIGNED    NOT NULL DEFAULT 0,
  `total_empresas_novas`     INT UNSIGNED    NOT NULL DEFAULT 0,
  `iniciada_em`              TIMESTAMP       NULL,
  `ultimo_lote_em`           TIMESTAMP       NULL,
  `concluida_em`             TIMESTAMP       NULL,
  `created_at`               TIMESTAMP       NULL,
  `updated_at`               TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `forn_buscas_status_updated_index` (`status`, `updated_at`),
  KEY `forn_buscas_usuario_index` (`usuario_id`),
  KEY `forn_buscas_ibge_index` (`codigo_ibge`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Contratações (chave natural: numero_controle_pncp).
-- ano_compra/sequencial_compra: necessários para buscar itens/resultados e montar o link do PNCP.
CREATE TABLE IF NOT EXISTS `forn_contratacoes` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `numero_controle_pncp` VARCHAR(60)     NOT NULL,
  `busca_id`             BIGINT UNSIGNED NULL,
  `orgao_cnpj`           CHAR(14)        NULL,
  `orgao_nome`           VARCHAR(255)    NULL,
  `ano_compra`           SMALLINT UNSIGNED NULL,
  `sequencial_compra`    INT UNSIGNED    NULL,
  `uf`                   CHAR(2)         NULL,
  `municipio`            VARCHAR(120)    NULL,
  `codigo_ibge`          CHAR(7)         NULL,
  `modalidade`           SMALLINT UNSIGNED NULL,
  `modalidade_nome`      VARCHAR(80)     NULL,
  `objeto`               TEXT            NULL,
  `valor_estimado`       DECIMAL(18,2)   NULL,
  `valor_homologado`     DECIMAL(18,2)   NULL,
  `data_publicacao`      DATETIME        NULL,
  `situacao`             VARCHAR(60)     NULL,
  `atas_processadas`     TINYINT(1)      NOT NULL DEFAULT 0,
  `payload`              JSON            NULL,
  `created_at`           TIMESTAMP       NULL,
  `updated_at`           TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_contratacoes_numero_unique` (`numero_controle_pncp`),
  KEY `forn_contratacoes_busca_index` (`busca_id`),
  KEY `forn_contratacoes_ibge_data_index` (`codigo_ibge`, `data_publicacao`),
  KEY `forn_contratacoes_uf_data_index` (`uf`, `data_publicacao`),
  KEY `forn_contratacoes_modalidade_index` (`modalidade`),
  KEY `forn_contratacoes_orgao_index` (`orgao_cnpj`),
  KEY `forn_contratacoes_data_index` (`data_publicacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Itens das contratações (tabela extra aprovada no plano: "o que a empresa vende").
CREATE TABLE IF NOT EXISTS `forn_contratacao_itens` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contratacao_id`          BIGINT UNSIGNED NOT NULL,
  `numero_item`             INT UNSIGNED    NOT NULL,
  `descricao`               TEXT            NULL,
  `quantidade`              DECIMAL(18,4)   NULL,
  `unidade_medida`          VARCHAR(40)     NULL,
  `valor_unitario_estimado` DECIMAL(18,4)   NULL,
  `valor_total`             DECIMAL(18,2)   NULL,
  `situacao`                VARCHAR(60)     NULL,
  `tem_resultado`           TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`              TIMESTAMP       NULL,
  `updated_at`              TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_contratacao_itens_unique` (`contratacao_id`, `numero_item`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empresas (só pessoa jurídica; CNPJ com 14 dígitos e DV validado na aplicação).
CREATE TABLE IF NOT EXISTS `forn_empresas` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cnpj`           CHAR(14)        NOT NULL,
  `razao_social`   VARCHAR(255)    NULL,
  `nome_fantasia`  VARCHAR(255)    NULL,
  `cnae_principal` VARCHAR(10)     NULL,
  `porte`          VARCHAR(40)     NULL,
  `uf`             CHAR(2)         NULL,
  `municipio`      VARCHAR(120)    NULL,
  `data_abertura`  DATE            NULL,
  `telefone`       VARCHAR(30)     NULL,
  `email`          VARCHAR(190)    NULL,
  `is_mei`         TINYINT(1)      NOT NULL DEFAULT 0,
  `enriquecida_em` TIMESTAMP       NULL,
  `created_at`     TIMESTAMP       NULL,
  `updated_at`     TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_empresas_cnpj_unique` (`cnpj`),
  KEY `forn_empresas_uf_municipio_index` (`uf`, `municipio`),
  KEY `forn_empresas_cnae_index` (`cnae_principal`),
  KEY `forn_empresas_razao_index` (`razao_social`(100)),
  KEY `forn_empresas_created_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Participações. numero_item = 0 significa "a contratação inteira" (NOT NULL de propósito:
-- UNIQUE com NULL deixaria passar duplicatas no MySQL).
CREATE TABLE IF NOT EXISTS `forn_participacoes` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`          BIGINT UNSIGNED NOT NULL,
  `contratacao_id`      BIGINT UNSIGNED NOT NULL,
  `numero_item`         INT UNSIGNED    NOT NULL DEFAULT 0,
  `situacao`            ENUM('vencedor','classificado','inabilitado','desclassificado','participante') NOT NULL DEFAULT 'participante',
  `motivo`              TEXT            NULL,
  `ordem_classificacao` SMALLINT UNSIGNED NULL,
  `valor_proposta`      DECIMAL(18,2)   NULL,
  `valor_homologado`    DECIMAL(18,2)   NULL,
  `origem`              ENUM('api_pncp','ata_ia') NOT NULL DEFAULT 'api_pncp',
  `revisado_por`        BIGINT UNSIGNED NULL,
  `created_at`          TIMESTAMP       NULL,
  `updated_at`          TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_participacoes_unique` (`empresa_id`, `contratacao_id`, `numero_item`),
  KEY `forn_participacoes_contratacao_index` (`contratacao_id`),
  KEY `forn_participacoes_situacao_index` (`situacao`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Execuções de automação (n8n, IA, PNCP, importação). resumo = JSON em texto.
CREATE TABLE IF NOT EXISTS `forn_execucoes` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipo`            ENUM('n8n','ia','pncp','import') NOT NULL,
  `referencia_tipo` VARCHAR(40)     NULL,
  `referencia_id`   BIGINT UNSIGNED NULL,
  `workflow`        VARCHAR(80)     NULL,
  `status`          ENUM('rodando','sucesso','erro') NOT NULL DEFAULT 'rodando',
  `iniciada_em`     TIMESTAMP       NULL,
  `finalizada_em`   TIMESTAMP       NULL,
  `duracao_ms`      INT UNSIGNED    NULL,
  `modelo_ia`       VARCHAR(80)     NULL,
  `tokens_entrada`  INT UNSIGNED    NULL,
  `tokens_saida`    INT UNSIGNED    NULL,
  `custo_estimado`  DECIMAL(12,6)   NULL,
  `resumo`          MEDIUMTEXT      NULL,
  `erro`            TEXT            NULL,
  `created_at`      TIMESTAMP       NULL,
  `updated_at`      TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `forn_execucoes_referencia_index` (`referencia_tipo`, `referencia_id`),
  KEY `forn_execucoes_tipo_status_index` (`tipo`, `status`, `iniciada_em`),
  KEY `forn_execucoes_status_index` (`status`, `iniciada_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
