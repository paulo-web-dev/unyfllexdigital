-- =============================================================================
-- Fornecedores Unyflex Digital — Vários contatos por lead
-- Rodar À MÃO, depois do 009. Só cria/altera tabelas forn_*. IDEMPOTENTE (pode rodar de novo).
--
--   * forn_lead_contatos: pessoas do lead (nome, cargo, telefone, WhatsApp, e-mail, observação),
--     no máximo 1 principal por lead (coluna gerada principal_lead + UNIQUE);
--   * migração: o contato da pré-inscrição (forn_leads.contato_*) vira o contato principal do lead
--     (tem_whatsapp = 1). Os campos contato_* ficam congelados como registro da pré-inscrição.
--     Os telefones da empresa (Receita) NÃO viram contatos;
--   * forn_lead_atividades: contato_id, telefone e contato_rotulo (com quem falou, gravado na hora);
--   * forn_propostas: contato_id (A/C escolhido entre os contatos).
--
-- Sem FOREIGN KEY, como o resto do módulo (apagar contatos é feito pelo código).
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/010_contatos.sql')));"
-- Conferência:
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoContatos());"
-- =============================================================================

CREATE TABLE IF NOT EXISTS `forn_lead_contatos` (
  `id`                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `lead_id`            BIGINT UNSIGNED NOT NULL,
  `nome`               VARCHAR(150)    NOT NULL,
  `cargo`              VARCHAR(80)     NULL,               -- texto livre (sugestões: Diretor, Sócio, Comercial…)
  `telefone`           VARCHAR(11)     NULL,               -- só dígitos (DDD + número)
  `tem_whatsapp`       TINYINT(1)      NOT NULL DEFAULT 0,
  `email`              VARCHAR(190)    NULL,
  `observacao`         VARCHAR(255)    NULL,
  `principal`          TINYINT(1)      NOT NULL DEFAULT 0,
  `principal_lead`     BIGINT UNSIGNED AS (IF(`principal` = 1, `lead_id`, NULL)) STORED,   -- garante 1 principal por lead
  `telefone_invalido`  TINYINT(1)      NOT NULL DEFAULT 0,
  `criado_por`         BIGINT UNSIGNED NULL,               -- forn_usuarios (NULL = sistema/migração/LP)
  `created_at`         TIMESTAMP       NULL,
  `updated_at`         TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_lead_contatos_principal_unique` (`principal_lead`),
  KEY `forn_lead_contatos_lead_index` (`lead_id`, `principal`),
  KEY `forn_lead_contatos_telefone_index` (`telefone`),
  KEY `forn_lead_contatos_email_index` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- forn_lead_atividades: com quem falou
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_lead_atividades' AND COLUMN_NAME = 'contato_id') = 0,
  'ALTER TABLE `forn_lead_atividades` ADD COLUMN `contato_id` BIGINT UNSIGNED NULL AFTER `resultado`, ADD INDEX `forn_lead_atividades_contato_index` (`contato_id`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_lead_atividades' AND COLUMN_NAME = 'telefone') = 0,
  'ALTER TABLE `forn_lead_atividades` ADD COLUMN `telefone` VARCHAR(11) NULL AFTER `contato_id`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_lead_atividades' AND COLUMN_NAME = 'contato_rotulo') = 0,
  'ALTER TABLE `forn_lead_atividades` ADD COLUMN `contato_rotulo` VARCHAR(240) NULL AFTER `telefone`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- forn_propostas: A/C escolhido entre os contatos
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_propostas' AND COLUMN_NAME = 'contato_id') = 0,
  'ALTER TABLE `forn_propostas` ADD COLUMN `contato_id` BIGINT UNSIGNED NULL AFTER `contato_ac`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Migração: contato da pré-inscrição → contato principal (só para lead que ainda não tem contato).
INSERT INTO `forn_lead_contatos`
  (`lead_id`, `nome`, `cargo`, `telefone`, `tem_whatsapp`, `email`, `observacao`, `principal`, `telefone_invalido`, `criado_por`, `created_at`, `updated_at`)
SELECT l.`id`,
       COALESCE(NULLIF(TRIM(l.`contato_nome`), ''), 'Contato da pré-inscrição'),
       NULL,
       NULLIF(l.`contato_whatsapp`, ''),
       IF(NULLIF(l.`contato_whatsapp`, '') IS NULL, 0, 1),
       NULLIF(LOWER(TRIM(l.`contato_email`)), ''),
       IF(l.`origem` = 'lp', 'Informado na pré-inscrição da LP', NULL),
       1,
       IF(NULLIF(l.`contato_whatsapp`, '') IS NULL, 0, l.`contato_whatsapp_invalido`),
       NULL, NOW(), NOW()
FROM `forn_leads` l
WHERE (NULLIF(l.`contato_whatsapp`, '') IS NOT NULL OR NULLIF(TRIM(l.`contato_email`), '') IS NOT NULL)
  AND NOT EXISTS (SELECT 1 FROM `forn_lead_contatos` c WHERE c.`lead_id` = l.`id`);
