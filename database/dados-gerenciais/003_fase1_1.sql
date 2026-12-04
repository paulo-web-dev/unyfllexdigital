-- =============================================================================
-- Dados Gerenciais Unyflex Digital — Fase 1.1 (coleta em lote com fila e coleta de mercado por UF)
-- Rodar À MÃO no MySQL 8, DEPOIS do 002_fase1.sql. Idempotente: pode rodar de novo sem efeito.
-- Não altera nenhuma tabela legada nem as forn_*. Sem este SQL o painel funciona como na Fase 1.
-- =============================================================================

-- Lote de coletas: um conjunto de municípios (ou os 12 meses de uma UF, no modo mercado) que a
-- fila dispara respeitando a concorrência global (DADOS_COLETA_CONCORRENCIA).
CREATE TABLE IF NOT EXISTS `dg_coleta_lotes` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `usuario_id`    BIGINT UNSIGNED NULL,
  `tipo`          ENUM('municipio','mercado') NOT NULL DEFAULT 'municipio',
  `ano`           SMALLINT UNSIGNED NOT NULL,
  `modo`          ENUM('completa','rapida','mercado') NOT NULL DEFAULT 'completa',
  `uf`            CHAR(2)         NULL COMMENT 'mercado: UF coletada; município: filtro de UF (vazio = todas)',
  `descricao`     VARCHAR(255)    NOT NULL,
  `filtro`        JSON            NULL COMMENT 'filtros usados na criação (uf, meso, micro, filtro, forcar)',
  `forcar`        TINYINT(1)      NOT NULL DEFAULT 0,
  `status`        ENUM('ativo','pausado','cancelado','concluido') NOT NULL DEFAULT 'ativo',
  `total`         INT UNSIGNED    NOT NULL DEFAULT 0,
  `pulados`       INT UNSIGNED    NOT NULL DEFAULT 0,
  `pausado_em`    TIMESTAMP       NULL,
  `cancelado_em`  TIMESTAMP       NULL,
  `concluido_em`  TIMESTAMP       NULL,
  `created_at`    TIMESTAMP       NULL,
  `updated_at`    TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `dg_coleta_lotes_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Estado global da fila (uma linha só, id = 1). Também serve de trava (SELECT ... FOR UPDATE)
-- para duas execuções do dados:fila/callbacks não dispararem a mesma vaga.
CREATE TABLE IF NOT EXISTS `dg_fila_estado` (
  `id`               TINYINT UNSIGNED NOT NULL,
  `limite_reduzido`  TINYINT(1)      NOT NULL DEFAULT 0 COMMENT '1 = concorrência caiu para 1 por causa de 429',
  `limite_anterior`  TINYINT UNSIGNED NULL,
  `reduzido_em`      TIMESTAMP       NULL,
  `reduzido_motivo`  VARCHAR(255)    NULL,
  `ultimo_429_em`    TIMESTAMP       NULL,
  `ultima_volta_em`  TIMESTAMP       NULL COMMENT 'última volta completa do dados:fila (aviso se parar)',
  `updated_at`       TIMESTAMP       NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO `dg_fila_estado` (`id`, `limite_reduzido`, `updated_at`) VALUES (1, 0, NOW());

-- Respostas 429 do PNCP informadas pelo n8n (janela de 10 min para reduzir a concorrência).
CREATE TABLE IF NOT EXISTS `dg_pncp_429` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `coleta_id`   BIGINT UNSIGNED NULL,
  `lote_id`     BIGINT UNSIGNED NULL,
  `quantidade`  INT UNSIGNED    NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `dg_pncp_429_created_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── dg_coletas ──────────────────────────────────────────────────────────────
-- codigo_ibge passa a aceitar vazio (coleta de mercado é por UF); novos status cancelada/falhou;
-- modo mercado; etapa recalculo (mercado: valores e resumos por município no fim de cada mês).
ALTER TABLE `dg_coletas`
  MODIFY `codigo_ibge` CHAR(7) NULL,
  MODIFY `modo`   ENUM('completa','rapida','mercado') NOT NULL DEFAULT 'completa',
  MODIFY `status` ENUM('na_fila','pendente','em_andamento','concluida','erro','cancelada','falhou') NOT NULL DEFAULT 'pendente',
  MODIFY `etapa`  ENUM('contratacoes','contratos','classificacao','recalculo') NOT NULL DEFAULT 'contratacoes';

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_coletas' AND COLUMN_NAME = 'lote_id') = 0,
  'ALTER TABLE `dg_coletas` ADD COLUMN `lote_id` BIGINT UNSIGNED NULL AFTER `posicao_fila`, ADD INDEX `dg_coletas_lote_status_index` (`lote_id`, `status`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_coletas' AND COLUMN_NAME = 'uf') = 0,
  'ALTER TABLE `dg_coletas` ADD COLUMN `uf` CHAR(2) NULL AFTER `codigo_ibge`, ADD COLUMN `mes` TINYINT UNSIGNED NULL AFTER `ano`, ADD INDEX `dg_coletas_uf_ano_mes_index` (`uf`, `ano`, `mes`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_coletas' AND COLUMN_NAME = 'tentativas') = 0,
  'ALTER TABLE `dg_coletas` ADD COLUMN `tentativas` TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `erro_mensagem`, ADD COLUMN `proxima_tentativa_em` TIMESTAMP NULL AFTER `tentativas`, ADD COLUMN `pncp_429` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `proxima_tentativa_em`, ADD INDEX `dg_coletas_reenvio_index` (`status`, `proxima_tentativa_em`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- dg_fila_estado.ultima_volta_em (quem já rodou uma versão anterior deste SQL).
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_fila_estado' AND COLUMN_NAME = 'ultima_volta_em') = 0,
  'ALTER TABLE `dg_fila_estado` ADD COLUMN `ultima_volta_em` TIMESTAMP NULL AFTER `ultimo_429_em`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ── dg_municipios: meso e microrregião do IBGE (preenchidas pelo dados:importar-municipios) ──
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_municipios' AND COLUMN_NAME = 'mesorregiao_id') = 0,
  'ALTER TABLE `dg_municipios` ADD COLUMN `mesorregiao_id` INT UNSIGNED NULL AFTER `uf`, ADD COLUMN `mesorregiao` VARCHAR(120) NULL AFTER `mesorregiao_id`, ADD COLUMN `microrregiao_id` INT UNSIGNED NULL AFTER `mesorregiao`, ADD COLUMN `microrregiao` VARCHAR(120) NULL AFTER `microrregiao_id`, ADD INDEX `dg_municipios_meso_index` (`uf`, `mesorregiao_id`), ADD INDEX `dg_municipios_micro_index` (`uf`, `microrregiao_id`)', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ── dg_resumos_municipio_ano: de onde vêm os números do município/ano ──
--   completa / rapida = coleta do município concluída nesse modo; mercado = só a coleta de mercado
--   da UF (dispensa e inexigibilidade, sem contratos): total contratado PARCIAL.
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dg_resumos_municipio_ano' AND COLUMN_NAME = 'cobertura') = 0,
  'ALTER TABLE `dg_resumos_municipio_ano` ADD COLUMN `cobertura` ENUM(''completa'',''rapida'',''mercado'') NULL AFTER `ano`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- Preenche a cobertura dos resumos que já existem (só onde ainda está vazia).
UPDATE `dg_resumos_municipio_ano` r
  JOIN (SELECT `codigo_ibge`, `ano`, MIN(CASE `modo` WHEN 'completa' THEN 1 ELSE 2 END) AS p
          FROM `dg_coletas`
         WHERE `status` = 'concluida' AND `modo` IN ('completa','rapida') AND `codigo_ibge` IS NOT NULL
         GROUP BY `codigo_ibge`, `ano`) c ON c.`codigo_ibge` = r.`codigo_ibge` AND c.`ano` = r.`ano`
   SET r.`cobertura` = IF(c.p = 1, 'completa', 'rapida')
 WHERE r.`cobertura` IS NULL;
