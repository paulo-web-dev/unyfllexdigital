-- =============================================================================
-- Fornecedores Unyflex Digital — Pagamento das propostas pelo Asaas
-- Rodar À MÃO, depois do 008. Só cria/altera tabelas forn_*. IDEMPOTENTE (pode rodar de novo).
--
--   * forn_pagamentos: cada cobrança criada no Asaas para uma proposta (Pix, cartão 1x–10x ou
--     boleto), criada sob demanda na página /proposta/{token}/pagar;
--   * forn_asaas_eventos: cada evento do webhook do Asaas que caiu no fluxo das propostas,
--     pelo id do evento (evt_…, UNIQUE): evento repetido é ignorado;
--   * forn_leads / forn_empresas: asaas_customer_id, para reaproveitar o cliente no Asaas;
--   * forn_execucoes: novo tipo "pagamento".
--
-- Execução (dentro do container):
--   php artisan tinker --execute="DB::unprepared(file_get_contents(base_path('database/fornecedores/009_pagamentos.sql')));"
-- Conferência:
--   php artisan tinker --execute="dump(App\Services\Fornecedores\Instalacao::diagnosticoPagamentos());"
-- =============================================================================

CREATE TABLE IF NOT EXISTS `forn_pagamentos` (
  `id`                     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `proposta_id`            BIGINT UNSIGNED NOT NULL,
  `lead_id`                BIGINT UNSIGNED NOT NULL,
  `forma`                  ENUM('pix','cartao','boleto') NOT NULL,
  `parcelas`               TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `valor_centavos`         INT UNSIGNED    NOT NULL,           -- valor total cobrado (calculado do snapshot)
  `asaas_customer_id`      VARCHAR(40)     NULL,
  `asaas_payment_id`       VARCHAR(40)     NULL,               -- cobrança (no parcelado: a 1ª parcela)
  `asaas_installment_id`   VARCHAR(40)     NULL,               -- parcelamento (cartão 2x a 10x)
  `invoice_url`            VARCHAR(255)    NULL,
  `external_reference`     VARCHAR(60)     NOT NULL,           -- PROP-FORN-2026-0007-P12
  `status_asaas`           VARCHAR(40)     NULL,               -- último status lido do Asaas (PENDING, CONFIRMED…)
  `status`                 ENUM('pendente','paga','vencida','cancelada','estornada','chargeback','erro') NOT NULL DEFAULT 'pendente',
  `vencimento`             DATE            NULL,
  `pago_em`                TIMESTAMP       NULL,
  `valor_pago_centavos`    INT UNSIGNED    NULL,               -- valor efetivamente pago (parcelado: soma das parcelas)
  `cancelado_em`           TIMESTAMP       NULL,
  `cancelado_por`          BIGINT UNSIGNED NULL,               -- forn_usuarios (NULL = sistema)
  `motivo_cancelamento`    VARCHAR(300)    NULL,
  `pagador_nome`           VARCHAR(150)    NOT NULL,
  `pagador_cpf_cnpj`       VARCHAR(14)     NOT NULL,           -- só dígitos
  `pagador_email`          VARCHAR(150)    NULL,
  `pagador_telefone`       VARCHAR(20)     NULL,               -- só dígitos
  `alerta`                 VARCHAR(40)     NULL,               -- estorno | chargeback | vencida | removida (fora do sistema)
  `alerta_em`              TIMESTAMP       NULL,
  `alerta_resolvido_em`    TIMESTAMP       NULL,
  `alerta_resolvido_por`   BIGINT UNSIGNED NULL,
  `erro`                   VARCHAR(500)    NULL,               -- mensagem do Asaas quando a criação falhou
  `created_at`             TIMESTAMP       NULL,
  `updated_at`             TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_pagamentos_payment_unique` (`asaas_payment_id`),
  UNIQUE KEY `forn_pagamentos_ref_unique` (`external_reference`),
  KEY `forn_pagamentos_proposta_index` (`proposta_id`, `status`),
  KEY `forn_pagamentos_installment_index` (`asaas_installment_id`),
  KEY `forn_pagamentos_lead_index` (`lead_id`),
  KEY `forn_pagamentos_status_index` (`status`, `vencimento`),
  KEY `forn_pagamentos_alerta_index` (`alerta`, `alerta_resolvido_em`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `forn_asaas_eventos` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id`      VARCHAR(60)     NOT NULL,                    -- evt_… (entrega "pelo menos uma vez": pode repetir)
  `tipo`          VARCHAR(60)     NOT NULL,                    -- PAYMENT_CONFIRMED…
  `payment_id`    VARCHAR(40)     NULL,
  `pagamento_id`  BIGINT UNSIGNED NULL,                        -- forn_pagamentos.id, quando reconhecido
  `payload`       JSON            NULL,                        -- sem dados de cartão (o Asaas não manda número nem CVV)
  `resultado`     VARCHAR(300)    NULL,
  `processado_em` TIMESTAMP       NULL,
  `created_at`    TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_asaas_eventos_event_unique` (`event_id`),
  KEY `forn_asaas_eventos_payment_index` (`payment_id`),
  KEY `forn_asaas_eventos_pagamento_index` (`pagamento_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Cliente do Asaas guardado no lead e na empresa (lead da LP pode não ter empresa)
-- ---------------------------------------------------------------------------
SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_leads' AND COLUMN_NAME = 'asaas_customer_id') = 0,
  'ALTER TABLE `forn_leads` ADD COLUMN `asaas_customer_id` VARCHAR(40) NULL AFTER `valor_vendido`', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

SET @sql := IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'forn_empresas' AND COLUMN_NAME = 'asaas_customer_id') = 0,
  'ALTER TABLE `forn_empresas` ADD COLUMN `asaas_customer_id` VARCHAR(40) NULL', 'SELECT 1');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- ---------------------------------------------------------------------------
-- forn_execucoes: novo tipo (MODIFY com a lista completa é idempotente)
-- ---------------------------------------------------------------------------
ALTER TABLE `forn_execucoes`
  MODIFY `tipo` ENUM('n8n','ia','pncp','import','enriquecimento','crm','atas','lp','pagamento') NOT NULL;
