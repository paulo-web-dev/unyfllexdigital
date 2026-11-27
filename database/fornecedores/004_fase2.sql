-- =============================================================================
-- Fornecedores Unyflex Digital — Fase 2 (CRM + enriquecimento de CNPJ)
-- Rodar À MÃO, depois do 003. Só cria/altera tabelas forn_*. IDEMPOTENTE:
--   * CREATE TABLE IF NOT EXISTS
--   * ADD COLUMN / ADD INDEX só se não existirem (checagem no information_schema
--     com PREPARE/EXECUTE e variáveis de usuário — sem DELIMITER, sem procedure)
--   * seeds com INSERT IGNORE (não sobrescrevem o que já foi configurado)
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/004_fase2.sql')));"
-- Conferência (o PDO pode não reportar erro de um comando no meio de um lote):
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoFase2());"
-- =============================================================================

-- ---------------------------------------------------------------------------
-- forn_empresas: colunas de enriquecimento
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_empresas';

SET @col := 'telefone2';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `telefone2` VARCHAR(30) NULL AFTER `telefone`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'telefone_invalido';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `telefone_invalido` TINYINT(1) NOT NULL DEFAULT 0 AFTER `telefone2`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'telefone2_invalido';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `telefone2_invalido` TINYINT(1) NOT NULL DEFAULT 0 AFTER `telefone_invalido`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'situacao_cadastral';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `situacao_cadastral` VARCHAR(40) NULL AFTER `nome_fantasia`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'cnae_descricao';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `cnae_descricao` VARCHAR(255) NULL AFTER `cnae_principal`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'natureza_juridica';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `natureza_juridica` VARCHAR(120) NULL AFTER `porte`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'codigo_ibge';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `codigo_ibge` CHAR(7) NULL AFTER `municipio`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'enriquecimento_status';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `enriquecimento_status` ENUM(''pendente'',''processando'',''ok'',''erro'',''nao_encontrado'') NOT NULL DEFAULT ''pendente'' AFTER `enriquecida_em`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'enriquecimento_tentativas';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `enriquecimento_tentativas` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `enriquecimento_status`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'fonte_enriquecimento';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `fonte_enriquecimento` VARCHAR(20) NULL AFTER `enriquecimento_tentativas`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'enriquecimento_erro';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `enriquecimento_erro` VARCHAR(500) NULL AFTER `fonte_enriquecimento`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'enriquecimento_solicitado_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `enriquecimento_solicitado_em` TIMESTAMP NULL AFTER `enriquecimento_erro`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'enriquecimento_reservado_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `enriquecimento_reservado_em` TIMESTAMP NULL AFTER `enriquecimento_solicitado_em`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_empresas_enriq_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_empresas` ADD INDEX `forn_empresas_enriq_index` (`enriquecimento_status`, `enriquecimento_tentativas`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_empresas_ibge_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_empresas` ADD INDEX `forn_empresas_ibge_index` (`codigo_ibge`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- forn_execucoes: novos tipos (MODIFY com a lista completa é idempotente)
ALTER TABLE `forn_execucoes`
  MODIFY `tipo` ENUM('n8n','ia','pncp','import','enriquecimento','crm') NOT NULL;

-- ---------------------------------------------------------------------------
-- CRM
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forn_leads` (
  `id`                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `empresa_id`              BIGINT UNSIGNED NOT NULL,
  `etapa`                   ENUM('novo','em_rota','contatado','interessado','proposta','matriculado','perdido','opt_out') NOT NULL DEFAULT 'novo',
  `score`                   TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `motivo_score`            VARCHAR(600)    NULL,
  `responsavel_id`          BIGINT UNSIGNED NULL,
  `proxima_acao_em`         TIMESTAMP       NULL,
  `motivo_perda`            VARCHAR(255)    NULL,
  `valor_potencial`         DECIMAL(12,2)   NULL,
  `ultimo_contato_em`       TIMESTAMP       NULL,
  `primeiro_atendimento_em` TIMESTAMP       NULL,
  `etapa_alterada_em`       TIMESTAMP       NULL,
  `created_at`              TIMESTAMP       NULL,
  `updated_at`              TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_leads_empresa_unique` (`empresa_id`),
  KEY `forn_leads_responsavel_etapa_index` (`responsavel_id`, `etapa`),
  KEY `forn_leads_etapa_score_index` (`etapa`, `score`),
  KEY `forn_leads_proxima_acao_index` (`proxima_acao_em`),
  KEY `forn_leads_ultimo_contato_index` (`ultimo_contato_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `forn_lead_atividades` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lead_id`       BIGINT UNSIGNED NOT NULL,
  `usuario_id`    BIGINT UNSIGNED NULL,
  `tipo`          ENUM('ligacao','whatsapp','email','nota','mudanca_etapa','tarefa') NOT NULL,
  `resultado`     ENUM('atendeu','nao_atendeu','caixa_postal','numero_invalido','retornar','sem_interesse','interessado') NULL,
  `descricao`     TEXT            NULL,
  `agendado_para` TIMESTAMP       NULL,
  `concluido_em`  TIMESTAMP       NULL,
  `created_at`    TIMESTAMP       NULL,
  `updated_at`    TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `forn_lead_atividades_lead_index` (`lead_id`, `created_at`),
  KEY `forn_lead_atividades_agenda_index` (`usuario_id`, `agendado_para`, `concluido_em`),
  KEY `forn_lead_atividades_tipo_index` (`tipo`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rotas de ligação. status: rascunho (editável) → aberta (liberada ao vendedor) → concluida.
CREATE TABLE IF NOT EXISTS `forn_rotas` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vendedor_id`   BIGINT UNSIGNED NOT NULL,
  `data`          DATE            NOT NULL,
  `status`        ENUM('rascunho','aberta','concluida') NOT NULL DEFAULT 'rascunho',
  `meta_ligacoes` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `gerada_por`    BIGINT UNSIGNED NULL,
  `liberada_em`   TIMESTAMP       NULL,
  `created_at`    TIMESTAMP       NULL,
  `updated_at`    TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_rotas_vendedor_data_unique` (`vendedor_id`, `data`),
  KEY `forn_rotas_data_status_index` (`data`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `forn_rota_itens` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `rota_id`         BIGINT UNSIGNED NOT NULL,
  `lead_id`         BIGINT UNSIGNED NOT NULL,
  `ordem`           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `status`          ENUM('pendente','feito','pulado') NOT NULL DEFAULT 'pendente',
  `motivo_inclusao` VARCHAR(20)     NULL,
  `atividade_id`    BIGINT UNSIGNED NULL,
  `created_at`      TIMESTAMP       NULL,
  `updated_at`      TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_rota_itens_unique` (`rota_id`, `lead_id`),
  KEY `forn_rota_itens_status_index` (`rota_id`, `status`, `ordem`),
  KEY `forn_rota_itens_lead_index` (`lead_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configurações (chave → valor JSON). A aplicação tem os mesmos padrões no código
-- (ConfigService): se uma chave não existir aqui, vale o padrão.
CREATE TABLE IF NOT EXISTS `forn_config` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `chave`        VARCHAR(80)     NOT NULL,
  `valor`        JSON            NULL,
  `atualizado_por` BIGINT UNSIGNED NULL,
  `created_at`   TIMESTAMP       NULL,
  `updated_at`   TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_config_chave_unique` (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `forn_config` (`chave`, `valor`, `created_at`, `updated_at`) VALUES
  ('score_pesos', '{"perdeu":30,"venceu":10,"participacao_12m":3,"participacao_12m_max":20,"porte_me_epp":15,"sede_municipio":10,"sede_uf":5,"telefone":15,"recente_60d":10}', NOW(), NOW()),
  ('motivos_perda', '["Sem interesse","Sem orçamento","Já fez o treinamento","Escolheu concorrente","Não participa mais de licitações","CNPJ inativo","Outro"]', NOW(), NOW()),
  ('dias_sem_contato', '15', NOW(), NOW()),
  ('limite_por_vendedor', '200', NOW(), NOW()),
  ('leads_automaticos', 'false', NOW(), NOW()),
  ('leads_incluir_mei', 'true', NOW(), NOW()),
  ('meta_ligacoes_padrao', '40', NOW(), NOW()),
  ('enriquecer_ufs', '[]', NOW(), NOW()),
  ('sede_codigo_ibge', '"4106902"', NOW(), NOW()),
  ('sede_uf', '"PR"', NOW(), NOW());
