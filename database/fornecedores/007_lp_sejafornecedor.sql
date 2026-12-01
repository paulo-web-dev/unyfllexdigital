-- =============================================================================
-- Fornecedores Unyflex Digital — LP "Seja Fornecedor" (pré-inscrição → CRM)
-- Rodar À MÃO, depois do 006. Só cria/altera tabelas forn_*. IDEMPOTENTE (mesmo padrão do 005/006).
--
--   * forn_leads: lead SEM empresa (empresa_id NULL), origem, contato informado na LP,
--     plano de interesse e data da última pré-inscrição;
--   * forn_empresas: razão social provisória (digitada na LP; o enriquecimento sobrescreve);
--   * forn_lead_etiquetas: etiquetas dos leads (ex.: "LP");
--   * forn_lp_inscricoes: toda pré-inscrição recebida (vale mesmo se o lead falhar);
--   * forn_execucoes: novo tipo "lp".
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/007_lp_sejafornecedor.sql')));"
-- Conferência:
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoLp());"
-- =============================================================================

-- ---------------------------------------------------------------------------
-- forn_leads: empresa opcional (MODIFY é idempotente; o UNIQUE aceita vários NULL)
-- ---------------------------------------------------------------------------
ALTER TABLE `forn_leads` MODIFY `empresa_id` BIGINT UNSIGNED NULL;

SET @tbl := 'forn_leads';

SET @col := 'origem';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `origem` ENUM(''pncp'',''lp'',''manual'') NOT NULL DEFAULT ''pncp'' AFTER `origem_documento_id`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'contato_nome';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `contato_nome` VARCHAR(150) NULL AFTER `origem`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'contato_email';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `contato_email` VARCHAR(190) NULL AFTER `contato_nome`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'contato_whatsapp';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `contato_whatsapp` VARCHAR(11) NULL AFTER `contato_email`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'contato_whatsapp_invalido';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `contato_whatsapp_invalido` TINYINT(1) NOT NULL DEFAULT 0 AFTER `contato_whatsapp`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'empresa_nome_informada';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `empresa_nome_informada` VARCHAR(190) NULL AFTER `contato_whatsapp_invalido`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'cidade_informada';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `cidade_informada` VARCHAR(120) NULL AFTER `empresa_nome_informada`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'segmento_informado';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `segmento_informado` VARCHAR(190) NULL AFTER `cidade_informada`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'plano_interesse';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `plano_interesse` VARCHAR(20) NULL AFTER `segmento_informado`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'lp_inscrito_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `lp_inscrito_em` TIMESTAMP NULL AFTER `plano_interesse`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_leads_origem_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_leads` ADD INDEX `forn_leads_origem_index` (`origem`, `etapa`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_leads_contato_whatsapp_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_leads` ADD INDEX `forn_leads_contato_whatsapp_index` (`contato_whatsapp`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_leads_contato_email_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_leads` ADD INDEX `forn_leads_contato_email_index` (`contato_email`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_leads_lp_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_leads` ADD INDEX `forn_leads_lp_index` (`lp_inscrito_em`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_empresas: razão social provisória (digitada na LP). O enriquecimento e o PNCP
-- sobrescrevem pelo dado oficial e zeram a marca.
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_empresas';

SET @col := 'razao_social_provisoria';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `razao_social_provisoria` TINYINT(1) NOT NULL DEFAULT 0 AFTER `razao_social`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- Etiquetas dos leads
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forn_lead_etiquetas` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lead_id`     BIGINT UNSIGNED NOT NULL,
  `etiqueta`    VARCHAR(40)     NOT NULL,
  `criado_por`  BIGINT UNSIGNED NULL,
  `created_at`  TIMESTAMP       NULL,
  `updated_at`  TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_lead_etiquetas_unique` (`lead_id`, `etiqueta`),
  KEY `forn_lead_etiquetas_etiqueta_index` (`etiqueta`, `lead_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Pré-inscrições da LP (gravadas antes de mexer no CRM: nada se perde se o lead falhar)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forn_lp_inscricoes` (
  `id`                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `form_id`             VARCHAR(40)     NOT NULL,
  `nome`                VARCHAR(150)    NOT NULL,
  `email`               VARCHAR(190)    NOT NULL,
  `whatsapp`            VARCHAR(11)     NOT NULL,
  `empresa`             VARCHAR(190)    NOT NULL,
  `cidade`              VARCHAR(120)    NOT NULL,
  `cnpj`                CHAR(14)        NULL,
  `plano`               ENUM('individual','dupla','equipe5') NOT NULL,
  `segmento`            VARCHAR(190)    NULL,
  `utm_source`          VARCHAR(255)    NULL,
  `utm_medium`          VARCHAR(255)    NULL,
  `utm_campaign`        VARCHAR(255)    NULL,
  `utm_id`              VARCHAR(255)    NULL,
  `utm_term`            VARCHAR(255)    NULL,
  `utm_content`         VARCHAR(255)    NULL,
  `fbclid`              VARCHAR(500)    NULL,
  `ip`                  VARCHAR(45)     NULL,
  `user_agent`          VARCHAR(500)    NULL,
  `consentimento_texto` TEXT            NULL,
  `consentimento_em`    TIMESTAMP       NULL,
  `status`              ENUM('recebida','processada','erro') NOT NULL DEFAULT 'recebida',
  `erro`                VARCHAR(500)    NULL,
  `lead_id`             BIGINT UNSIGNED NULL,
  `empresa_id`          BIGINT UNSIGNED NULL,
  `lead_novo`           TINYINT(1)      NOT NULL DEFAULT 0,
  `created_at`          TIMESTAMP       NULL,
  `updated_at`          TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `forn_lp_inscricoes_lead_index` (`lead_id`, `created_at`),
  KEY `forn_lp_inscricoes_status_index` (`status`, `created_at`),
  KEY `forn_lp_inscricoes_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- forn_execucoes: novo tipo (MODIFY com a lista completa é idempotente)
-- ---------------------------------------------------------------------------
ALTER TABLE `forn_execucoes`
  MODIFY `tipo` ENUM('n8n','ia','pncp','import','enriquecimento','crm','atas','lp') NOT NULL;
