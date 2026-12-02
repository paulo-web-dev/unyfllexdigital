-- =============================================================================
-- Dados Gerenciais Unyflex Digital — Fase 0 (fundação)
-- Rodar À MÃO no MySQL (phpMyAdmin/CLI). Idempotente: CREATE TABLE IF NOT EXISTS
-- e sementes com INSERT IGNORE (rodar de novo não duplica nada).
-- Não altera nenhuma tabela legada nem as forn_*. Ordem: 001_fase0.sql → 002_fase1.sql.
-- Depois: php artisan dados:criar-admin
--         php artisan dados:importar-municipios PR SC
-- =============================================================================

-- Usuários do ambiente (guard "dados"). Independente de `users`/`power` e de `forn_usuarios`.
CREATE TABLE IF NOT EXISTS `dg_usuarios` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome`            VARCHAR(120)    NOT NULL,
  `email`           VARCHAR(190)    NOT NULL,
  `password`        VARCHAR(255)    NOT NULL,
  `papel`           ENUM('admin','gestor','consulta') NOT NULL DEFAULT 'consulta',
  `ativo`           TINYINT(1)      NOT NULL DEFAULT 1,
  `remember_token`  VARCHAR(100)    NULL,
  `ultimo_login_em` TIMESTAMP       NULL,
  `created_at`      TIMESTAMP       NULL,
  `updated_at`      TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_usuarios_email_unique` (`email`),
  KEY `dg_usuarios_papel_ativo_index` (`papel`, `ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tokens de "esqueci minha senha" do broker `dados` (config/auth.php).
-- Mesmo formato da password_reset_tokens do Laravel 10.
CREATE TABLE IF NOT EXISTS `dg_password_resets` (
  `email`      VARCHAR(190) NOT NULL,
  `token`      VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP    NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Municípios (importados da API de localidades do IBGE pelo comando dados:importar-municipios).
-- `cliente`, `cliente_desde` e `observacoes` são editados no painel e nunca sobrescritos pela importação.
CREATE TABLE IF NOT EXISTS `dg_municipios` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `codigo_ibge`      CHAR(7)         NOT NULL,
  `nome`             VARCHAR(120)    NOT NULL,
  `uf`               CHAR(2)         NOT NULL,
  `cliente`          TINYINT(1)      NOT NULL DEFAULT 0,
  `cliente_desde`    DATE            NULL,
  `observacoes`      TEXT            NULL,
  `ultima_coleta_em` TIMESTAMP       NULL,
  `created_at`       TIMESTAMP       NULL,
  `updated_at`       TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_municipios_codigo_ibge_unique` (`codigo_ibge`),
  KEY `dg_municipios_uf_nome_index` (`uf`, `nome`),
  KEY `dg_municipios_cliente_index` (`cliente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- CNPJs da Unyflex (o fornecedor com um destes CNPJs é "Unyflex": is_unyflex nos valores).
CREATE TABLE IF NOT EXISTS `dg_cnpjs_proprios` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cnpj`       CHAR(14)        NOT NULL,
  `nome`       VARCHAR(190)    NOT NULL,
  `ativo`      TINYINT(1)      NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP       NULL,
  `updated_at` TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_cnpjs_proprios_cnpj_unique` (`cnpj`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `dg_cnpjs_proprios` (`cnpj`, `nome`, `ativo`, `created_at`, `updated_at`) VALUES
  ('55930096000189', 'UNYFLEX - UNYGOV', 1, NOW(), NOW());

-- Regras de classificação (CONTEXTO §7.2 e §12.6).
--   tipo   amparo: termo = código do amparo legal no PNCP (campo amparo) → categoria direto (alta confiança);
--          inclui: o termo soma `peso` à categoria;  exclui: o termo subtrai `peso` da categoria
--                  E é retirado do texto antes de procurar os termos de inclusão
--                  (ex.: "curso d'água" não conta como "curso").
--   campo  objeto (objeto + informação complementar) | item (descrição dos itens) | todos | amparo
--   Comparação sem acento, minúscula, por PALAVRA INTEIRA ("concurso" não casa com "curso").
--   Termo terminado em * = prefixo ("capacit*" casa capacitação, capacitar...).
--   Vence a categoria com a maior soma positiva; empate favorece capacitação.
CREATE TABLE IF NOT EXISTS `dg_regras_classificacao` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipo`       ENUM('amparo','inclui','exclui') NOT NULL,
  `termo`      VARCHAR(190)    NOT NULL,
  `campo`      ENUM('objeto','item','todos','amparo') NOT NULL DEFAULT 'todos',
  `categoria`  ENUM('capacitacao','consultoria','outros') NOT NULL DEFAULT 'capacitacao',
  `peso`       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `ativo`      TINYINT(1)      NOT NULL DEFAULT 1,
  `observacao` VARCHAR(255)    NULL,
  `created_at` TIMESTAMP       NULL,
  `updated_at` TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dg_regras_unica` (`tipo`, `termo`, `campo`, `categoria`),
  KEY `dg_regras_ativo_index` (`ativo`, `tipo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `dg_regras_classificacao` (`tipo`, `termo`, `campo`, `categoria`, `peso`, `ativo`, `observacao`, `created_at`, `updated_at`) VALUES
  -- Amparo legal (tabela /api/pncp/v1/amparos-legais, confirmada em 02/12/2026)
  ('amparo', '13',  'amparo', 'capacitacao', 10, 1, 'Lei 14.133/2021, Art. 74, III, f — treinamento e aperfeiçoamento de pessoal', NOW(), NOW()),
  ('amparo', '110', 'amparo', 'capacitacao', 10, 1, 'Lei 13.303/2016, Art. 30, II, f — treinamento e aperfeiçoamento de pessoal (estatais)', NOW(), NOW()),
  -- Inclusão: capacitação
  ('inclui', 'capacitação',              'todos', 'capacitacao', 2, 1, NULL, NOW(), NOW()),
  ('inclui', 'treinamento',              'todos', 'capacitacao', 2, 1, NULL, NOW(), NOW()),
  ('inclui', 'curso',                    'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'cursos',                   'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'inscrição',                'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'inscrições',               'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'seminário',                'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'congresso',                'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'EAD',                      'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'palestra',                 'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'workshop',                 'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'aperfeiçoamento',          'todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'qualificação profissional','todos', 'capacitacao', 1, 1, NULL, NOW(), NOW()),
  -- Inclusão: consultoria
  ('inclui', 'consultoria',              'todos', 'consultoria', 1, 1, NULL, NOW(), NOW()),
  ('inclui', 'assessoria',               'todos', 'consultoria', 1, 1, NULL, NOW(), NOW()),
  -- Exclusão (falsos positivos de capacitação)
  ('exclui', 'capacitação de rede',      'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'curso d''água',            'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'curso de água',            'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'cursos d''água',           'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'inscrição estadual',       'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'inscrição municipal',      'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'inscrição imobiliária',    'todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'inscrição em dívida ativa','todos', 'capacitacao', 3, 1, NULL, NOW(), NOW()),
  ('exclui', 'concurso público',         'todos', 'capacitacao', 3, 1, 'Decisão 12.6', NOW(), NOW()),
  ('exclui', 'processo seletivo',        'todos', 'capacitacao', 3, 1, 'Decisão 12.6', NOW(), NOW()),
  ('exclui', 'transporte escolar',       'todos', 'capacitacao', 3, 1, 'Decisão 12.6', NOW(), NOW()),
  ('exclui', 'transporte universitário', 'todos', 'capacitacao', 3, 1, 'Decisão 12.6', NOW(), NOW());

-- Log de cada execução de automação (mesma estrutura de forn_execucoes, tabela própria).
--   tipo: n8n | ia | pncp | import | classificacao
CREATE TABLE IF NOT EXISTS `dg_execucoes` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tipo`            VARCHAR(30)     NOT NULL,
  `referencia_tipo` VARCHAR(40)     NULL,
  `referencia_id`   BIGINT UNSIGNED NULL,
  `workflow`        VARCHAR(80)     NULL,
  `status`          ENUM('rodando','sucesso','erro') NOT NULL DEFAULT 'rodando',
  `iniciada_em`     TIMESTAMP       NULL,
  `finalizada_em`   TIMESTAMP       NULL,
  `duracao_ms`      BIGINT UNSIGNED NULL,
  `modelo_ia`       VARCHAR(80)     NULL,
  `tokens_entrada`  INT UNSIGNED    NULL,
  `tokens_saida`    INT UNSIGNED    NULL,
  `custo_estimado`  DECIMAL(12,6)   NULL,
  `resumo`          MEDIUMTEXT      NULL,
  `erro`            TEXT            NULL,
  `created_at`      TIMESTAMP       NULL,
  `updated_at`      TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `dg_execucoes_referencia_index` (`referencia_tipo`, `referencia_id`),
  KEY `dg_execucoes_status_index` (`status`, `created_at`),
  KEY `dg_execucoes_tipo_index` (`tipo`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
