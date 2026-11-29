-- =============================================================================
-- Fornecedores Unyflex Digital — Fase 3B (buscas recorrentes, freios de custo das atas,
-- lead para perdedor recente, retorno das atas)
-- Rodar À MÃO, depois do 005. Só cria/altera tabelas forn_*. IDEMPOTENTE (mesmo padrão do 004/005).
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/006_fase3b.sql')));"
-- Conferência:
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoFase3b());"
-- =============================================================================

-- ---------------------------------------------------------------------------
-- Alvos das buscas recorrentes (o n8n roda todo dia; endpoint /contratacoes/atualizacao)
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `forn_alvos` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome`             VARCHAR(120)    NOT NULL,
  `uf`               CHAR(2)         NOT NULL,
  `codigo_ibge`      CHAR(7)         NULL,
  `municipio_nome`   VARCHAR(120)    NULL,
  `modalidades`      JSON            NOT NULL,
  `dias`             TINYINT UNSIGNED NOT NULL DEFAULT 2,
  `ativo`            TINYINT(1)      NOT NULL DEFAULT 0,
  `ultima_rodada_em` TIMESTAMP       NULL,
  `created_at`       TIMESTAMP       NULL,
  `updated_at`       TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_alvos_nome_unique` (`nome`),
  KEY `forn_alvos_ativo_index` (`ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Alvos iniciais DESATIVADOS (ativar na tela Buscas › Recorrentes)
INSERT IGNORE INTO `forn_alvos` (`nome`, `uf`, `codigo_ibge`, `municipio_nome`, `modalidades`, `dias`, `ativo`, `created_at`, `updated_at`) VALUES
  ('PR inteiro — pregão e concorrência eletrônicos', 'PR', NULL, NULL, '[6,4]', 2, 0, NOW(), NOW()),
  ('SC inteiro — pregão e concorrência eletrônicos', 'SC', NULL, NULL, '[6,4]', 2, 0, NOW(), NOW());

-- ---------------------------------------------------------------------------
-- forn_buscas: origem recorrente + endpoint usado no PNCP
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_buscas';

SET @col := 'alvo_id';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_buscas` ADD COLUMN `alvo_id` BIGINT UNSIGNED NULL AFTER `usuario_id`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'endpoint';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_buscas` ADD COLUMN `endpoint` ENUM(''publicacao'',''atualizacao'') NOT NULL DEFAULT ''publicacao'' AFTER `fonte`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Uma busca por alvo e período: a rodada do mesmo dia não duplica (manual: alvo_id NULL).
SET @idx := 'forn_buscas_alvo_periodo_unique';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_buscas` ADD UNIQUE KEY `forn_buscas_alvo_periodo_unique` (`alvo_id`, `data_inicial`, `data_final`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_contratacoes: novo status "pulada" (sistema que publica ata só com o vencedor)
-- ---------------------------------------------------------------------------
ALTER TABLE `forn_contratacoes`
  MODIFY `atas_status` ENUM('pendente','processando','ok','sem_ata','erro','pulada') NOT NULL DEFAULT 'pendente';

-- ---------------------------------------------------------------------------
-- forn_documentos: custo real da leitura e quantos perdedores trouxe
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_documentos';

SET @col := 'custo_usd';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_documentos` ADD COLUMN `custo_usd` DECIMAL(12,6) NULL AFTER `execucao_ia_id`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'tokens_entrada';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_documentos` ADD COLUMN `tokens_entrada` INT UNSIGNED NULL AFTER `custo_usd`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'tokens_saida';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_documentos` ADD COLUMN `tokens_saida` INT UNSIGNED NULL AFTER `tokens_entrada`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'perdedores';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_documentos` ADD COLUMN `perdedores` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `tokens_saida`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_empresas: data da perda mais recente lida em ata (selo e peso do score)
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_empresas';

SET @col := 'ultima_perda_ata_em';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `ultima_perda_ata_em` DATE NULL AFTER `enriquecida_em`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_empresas_perda_ata_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_empresas` ADD INDEX `forn_empresas_perda_ata_index` (`ultima_perda_ata_em`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_leads: lead criado automaticamente a partir de uma ata
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_leads';

SET @col := 'origem_documento_id';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `origem_documento_id` BIGINT UNSIGNED NULL AFTER `empresa_id`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @idx := 'forn_leads_origem_documento_index';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND INDEX_NAME = @idx) = 0,
  'ALTER TABLE `forn_leads` ADD INDEX `forn_leads_origem_documento_index` (`origem_documento_id`, `created_at`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- Configurações (INSERT IGNORE: não sobrescreve o que já foi ajustado na tela)
-- cotacao_dolar fica VAZIO de propósito: sem ela o modo automático de atas não roda.
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO `forn_config` (`chave`, `valor`, `created_at`, `updated_at`) VALUES
  ('atas_incluir_homologacao', 'false', NOW(), NOW()),
  ('atas_sistemas_pular', '["AZ INFORMATICA"]', NOW(), NOW()),
  ('atas_modalidades_auto', '[6,4]', NOW(), NOW()),
  ('atas_limite_documentos_dia', '30', NOW(), NOW()),
  ('atas_limite_custo_dia_brl', '15', NOW(), NOW()),
  ('cotacao_dolar', 'null', NOW(), NOW()),
  ('leads_perdedor_ata', 'true', NOW(), NOW()),
  ('perdedor_recente_dias', '60', NOW(), NOW());
