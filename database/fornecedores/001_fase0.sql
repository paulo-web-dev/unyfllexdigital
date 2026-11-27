-- =============================================================================
-- Fornecedores Unyflex Digital — Fase 0 (fundação)
-- Rodar À MÃO no MySQL (phpMyAdmin/CLI). Idempotente: CREATE TABLE IF NOT EXISTS.
-- Não altera nenhuma tabela legada. Ordem: 001_fase0.sql → 002_fase1.sql.
-- Depois: php artisan fornecedores:criar-admin
-- =============================================================================

-- Usuários do ambiente (guard "fornecedores"). Independente de `users`/`power`.
CREATE TABLE IF NOT EXISTS `forn_usuarios` (
  `id`                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nome`              VARCHAR(120)    NOT NULL,
  `email`             VARCHAR(190)    NOT NULL,
  `password`          VARCHAR(255)    NOT NULL,
  `papel`             ENUM('admin','gestor','vendedor') NOT NULL DEFAULT 'vendedor',
  `telefone`          VARCHAR(20)     NULL,
  `ramal`             VARCHAR(10)     NULL,
  `meta_ligacoes_dia` SMALLINT UNSIGNED NULL,
  `ativo`             TINYINT(1)      NOT NULL DEFAULT 1,
  `remember_token`    VARCHAR(100)    NULL,
  `ultimo_login_em`   TIMESTAMP       NULL,
  `created_at`        TIMESTAMP       NULL,
  `updated_at`        TIMESTAMP       NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `forn_usuarios_email_unique` (`email`),
  KEY `forn_usuarios_papel_ativo_index` (`papel`, `ativo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tokens de "esqueci minha senha" do broker `fornecedores` (config/auth.php).
-- Mesmo formato da password_reset_tokens do Laravel 10.
CREATE TABLE IF NOT EXISTS `forn_password_resets` (
  `email`      VARCHAR(190) NOT NULL,
  `token`      VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP    NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
