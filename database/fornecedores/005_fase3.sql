-- =============================================================================
-- Fornecedores Unyflex Digital — Fase 3 (atas com IA)
-- Rodar À MÃO, depois do 004. Só cria/altera tabelas forn_*. IDEMPOTENTE
-- (mesmo padrão do 004: information_schema + PREPARE/EXECUTE, sem DELIMITER).
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/005_fase3.sql')));"
-- Conferência:
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoFase3());"
-- =============================================================================

-- ---------------------------------------------------------------------------
-- Documentos (anexos do PNCP candidatos a ata). Um por (contratação, sequencial do PNCP).
-- status_extracao: aguardando → extraido | sem_participantes | ignorado | duplicado | erro
-- revisao_status:  nao_requer | pendente → aprovado | rejeitado
-- alteracoes: o que a extração mudou em forn_participacoes (para desfazer ao rejeitar).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forn_documentos` (
  `id`                   BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `contratacao_id`       BIGINT UNSIGNED NOT NULL,
  `sequencial_documento` INT UNSIGNED    NOT NULL,
  `tipo_documento_id`    SMALLINT UNSIGNED NULL,
  `tipo`                 VARCHAR(80)     NULL,
  `titulo`               VARCHAR(255)    NULL,
  `url_origem`           VARCHAR(500)    NOT NULL,
  `caminho`              VARCHAR(255)    NULL,
  `tamanho_bytes`        INT UNSIGNED    NULL,
  `hash_sha256`          CHAR(64)        NULL,
  `duplicado_de`         BIGINT UNSIGNED NULL,
  `tem_texto`            TINYINT(1)      NULL,
  `ocr_usado`            TINYINT(1)      NULL,
  `status_extracao`      ENUM('aguardando','extraido','sem_participantes','ignorado','duplicado','erro') NOT NULL DEFAULT 'aguardando',
  `tentativas`           TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `erro`                 VARCHAR(1000)   NULL,
  `tipo_identificado`    VARCHAR(40)     NULL,
  `json_extraido`        JSON            NULL,
  `alteracoes`           JSON            NULL,
  `totais`               JSON            NULL,
  `execucao_ia_id`       BIGINT UNSIGNED NULL,
  `revisao_status`       ENUM('nao_requer','pendente','aprovado','rejeitado') NOT NULL DEFAULT 'nao_requer',
  `revisao_motivo`       VARCHAR(500)    NULL,
  `revisado_por`         BIGINT UNSIGNED NULL,
  `revisado_em`          TIMESTAMP       NULL,
  `extraido_em`          TIMESTAMP       NULL,
  `created_at`           TIMESTAMP       NULL,
  `updated_at`           TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_documentos_seq_unique` (`contratacao_id`, `sequencial_documento`),
  UNIQUE KEY `forn_documentos_hash_unique` (`hash_sha256`),
  KEY `forn_documentos_status_index` (`status_extracao`),
  KEY `forn_documentos_revisao_index` (`revisao_status`, `extraido_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- forn_contratacoes: fila de atas
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_contratacoes';

SET @col := 'atas_status';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_contratacoes` ADD COLUMN `atas_status` ENUM(''pendente'',''processando'',''ok'',''sem_ata'',''erro'') NOT NULL DEFAULT ''pendente'' AFTER `atas_processadas`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'atas_tentativas';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_contratacoes` ADD COLUMN `atas_tentativas` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `atas_status`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'atas_erro';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_contratacoes` ADD COLUMN `atas_erro` VARCHAR(500) NULL AFTER `atas_tentativas`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'atas_solicitado_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_contratacoes` ADD COLUMN `atas_solicitado_em` TIMESTAMP NULL AFTER `atas_erro`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'atas_reservado_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_contratacoes` ADD COLUMN `atas_reservado_em` TIMESTAMP NULL AFTER `atas_solicitado_em`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'atas_processadas_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_contratacoes` ADD COLUMN `atas_processadas_em` TIMESTAMP NULL AFTER `atas_reservado_em`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_contratacoes_atas_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_contratacoes` ADD INDEX `forn_contratacoes_atas_index` (`atas_status`, `atas_tentativas`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_participacoes: de qual documento veio a linha (origem ata_ia)
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_participacoes';

SET @col := 'documento_id';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_participacoes` ADD COLUMN `documento_id` BIGINT UNSIGNED NULL AFTER `origem`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_participacoes_documento_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_participacoes` ADD INDEX `forn_participacoes_documento_index` (`documento_id`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- forn_execucoes: novo tipo (MODIFY com a lista completa é idempotente)
ALTER TABLE `forn_execucoes`
  MODIFY `tipo` ENUM('n8n','ia','pncp','import','enriquecimento','crm','atas') NOT NULL;

-- ---------------------------------------------------------------------------
-- Configurações (INSERT IGNORE: não sobrescreve o que já foi ajustado na tela)
-- atas_automatico = false: só entram na fila as contratações pedidas pelo botão
-- "Processar atas" (cada documento custa uma chamada à IA).
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `forn_config` (`chave`, `valor`, `created_at`, `updated_at`) VALUES
  ('atas_automatico', 'false', NOW(), NOW()),
  ('atas_amostra_percentual', '10', NOW(), NOW()),
  ('atas_confianca_minima', '70', NOW(), NOW());
