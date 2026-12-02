-- =============================================================================
-- Fornecedores Unyflex Digital — Gerador de Propostas da Imersão Seja Fornecedor
-- Rodar À MÃO, depois do 007. Só cria/altera tabelas forn_*. IDEMPOTENTE (pode rodar de novo).
--
--   * forn_propostas: proposta comercial (valores, snapshot congelado, status, aprovação, PDF,
--     link público por token e contadores de visualização);
--   * forn_proposta_visualizacoes: cada abertura do link público (data/hora, IP, user agent, robô);
--   * forn_proposta_sequencias: numeração PROP-FORN-AAAA-NNNN por ano (linha travada na transação);
--   * forn_leads: inscrições vendidas e valor vendido (soma das propostas pagas);
--   * forn_lead_atividades: novo tipo "proposta".
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/008_propostas.sql')));"
-- Conferência:
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoPropostas());"
-- =============================================================================

CREATE TABLE IF NOT EXISTS `forn_propostas` (
  `id`                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `numero`                   VARCHAR(20)     NULL,              -- PROP-FORN-2026-0001 (NULL enquanto rascunho)
  `token`                    CHAR(48)        NULL,              -- link público /proposta/{token} (NULL enquanto rascunho)
  `lead_id`                  BIGINT UNSIGNED NOT NULL,
  `consultor_id`             BIGINT UNSIGNED NOT NULL,          -- forn_usuarios (quem assina a proposta)
  `criado_por`               BIGINT UNSIGNED NULL,
  `status`                   ENUM('rascunho','aguardando_aprovacao','pronta','enviada','visualizada','aceita','paga','recusada','expirada','cancelada') NOT NULL DEFAULT 'rascunho',
  `contato_ac`               VARCHAR(150)    NULL,              -- "A/C" da proposta
  `participantes`            SMALLINT UNSIGNED NOT NULL,
  `participantes_nomes`      TEXT            NULL,              -- JSON: lista de nomes (opcional)
  `valor_tabela`             DECIMAL(12,2)   NOT NULL,
  `desconto_percentual`      DECIMAL(5,2)    NOT NULL DEFAULT 0,
  `desconto_valor`           DECIMAL(12,2)   NOT NULL DEFAULT 0,
  `valor_final`              DECIMAL(12,2)   NOT NULL,
  `valor_pix`                DECIMAL(12,2)   NOT NULL,
  `parcelas`                 TINYINT UNSIGNED NOT NULL DEFAULT 10,
  `valor_parcela`            DECIMAL(12,2)   NOT NULL,
  `validade`                 DATE            NOT NULL,
  `observacao`               VARCHAR(300)    NULL,              -- condição especial (página de investimento)
  `snapshot`                 JSON            NULL,              -- tudo o que o documento mostra, congelado na geração
  `aprovacao_status`         ENUM('nao_requer','pendente','aprovada','recusada') NOT NULL DEFAULT 'nao_requer',
  `aprovacao_obs`            VARCHAR(500)    NULL,
  `aprovado_por`             BIGINT UNSIGNED NULL,
  `aprovado_em`              TIMESTAMP       NULL,
  `pdf_caminho`              VARCHAR(255)    NULL,              -- relativo a storage/app (fora de public/)
  `pdf_bytes`                INT UNSIGNED    NULL,
  `pdf_gerado_em`            TIMESTAMP       NULL,
  `emitida_em`               TIMESTAMP       NULL,              -- quando recebeu número e snapshot
  `enviada_em`               TIMESTAMP       NULL,
  `aceita_em`                TIMESTAMP       NULL,
  `paga_em`                  TIMESTAMP       NULL,
  `valor_pago`               DECIMAL(12,2)   NULL,
  `forma_pagamento`          VARCHAR(20)     NULL,              -- pix | cartao | boleto
  `recusada_em`              TIMESTAMP       NULL,
  `motivo_recusa`            VARCHAR(500)    NULL,
  `cancelada_em`             TIMESTAMP       NULL,
  `expirada_em`              TIMESTAMP       NULL,
  `visualizacoes`            INT UNSIGNED    NOT NULL DEFAULT 0, -- só aberturas de pessoas (sem robôs, sem usuário do painel)
  `primeira_visualizacao_em` TIMESTAMP       NULL,
  `ultima_visualizacao_em`   TIMESTAMP       NULL,
  `created_at`               TIMESTAMP       NULL,
  `updated_at`               TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_propostas_numero_unique` (`numero`),
  UNIQUE KEY `forn_propostas_token_unique` (`token`),
  KEY `forn_propostas_lead_index` (`lead_id`, `created_at`),
  KEY `forn_propostas_consultor_index` (`consultor_id`, `status`),
  KEY `forn_propostas_status_index` (`status`, `validade`),
  KEY `forn_propostas_emitida_index` (`emitida_em`),
  KEY `forn_propostas_paga_index` (`paga_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `forn_proposta_visualizacoes` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `proposta_id`  BIGINT UNSIGNED NOT NULL,
  `ip`           VARCHAR(45)     NULL,
  `user_agent`   VARCHAR(500)    NULL,
  `robo`         TINYINT(1)      NOT NULL DEFAULT 0,  -- prévia de link (WhatsApp, Facebook, Telegram…): registrada, não conta
  `created_at`   TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  KEY `forn_proposta_visualizacoes_proposta_index` (`proposta_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Numeração sem colisão: a linha do ano é travada (SELECT … FOR UPDATE) dentro da transação que grava a proposta.
CREATE TABLE IF NOT EXISTS `forn_proposta_sequencias` (
  `ano`         SMALLINT UNSIGNED NOT NULL,
  `ultimo`      INT UNSIGNED      NOT NULL DEFAULT 0,
  `updated_at`  TIMESTAMP         NULL,
  PRIMARY KEY (`ano`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- forn_leads: resultado das propostas pagas (recalculado pela soma, nunca somado à mão)
-- ---------------------------------------------------------------------------
SET @tbl := 'forn_leads';

SET @col := 'inscricoes_vendidas';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `inscricoes_vendidas` SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER `valor_potencial`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @col := 'valor_vendido';
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @tbl AND COLUMN_NAME = @col) = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `valor_vendido` DECIMAL(12,2) NULL AFTER `inscricoes_vendidas`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_lead_atividades: novo tipo (MODIFY com a lista completa é idempotente)
-- ---------------------------------------------------------------------------
ALTER TABLE `forn_lead_atividades`
  MODIFY `tipo` ENUM('ligacao','whatsapp','email','nota','mudanca_etapa','tarefa','proposta') NOT NULL;
