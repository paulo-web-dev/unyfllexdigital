-- =============================================================================
-- Fornecedores Unyflex Digital — Fase 1, ajustes
-- Rodar À MÃO, depois do 002_fase1.sql. Idempotente (IF NOT EXISTS / INSERT IGNORE).
-- Não altera nenhuma tabela legada.
--
-- Vínculo N:N busca ↔ contratação. Os totais de cada busca (total_contratacoes) passam a
-- contar por esta tabela. forn_contratacoes.busca_id continua existindo e passa a significar
-- "PRIMEIRA busca que encontrou a contratação" (a aplicação só grava na criação).
-- =============================================================================

CREATE TABLE IF NOT EXISTS `forn_busca_contratacoes` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `busca_id`       BIGINT UNSIGNED NOT NULL,
  `contratacao_id` BIGINT UNSIGNED NOT NULL,
  `created_at`     TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_busca_contratacoes_unique` (`busca_id`, `contratacao_id`),
  KEY `forn_busca_contratacoes_contratacao_index` (`contratacao_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill: vincula o que já foi coletado à busca registrada em forn_contratacoes.busca_id.
-- (Se o 002 acabou de ser rodado e ainda não houve busca, não insere nada.)
INSERT IGNORE INTO `forn_busca_contratacoes` (`busca_id`, `contratacao_id`, `created_at`)
SELECT `busca_id`, `id`, NOW()
FROM `forn_contratacoes`
WHERE `busca_id` IS NOT NULL;

-- Recalcula os totais de contratações das buscas a partir do vínculo.
UPDATE `forn_buscas` b
SET b.`total_contratacoes` = (
  SELECT COUNT(*) FROM `forn_busca_contratacoes` bc WHERE bc.`busca_id` = b.`id`
);
