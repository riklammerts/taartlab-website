-- Taartlab Loyalty, migratie 003: blijven ingelogd op de webkaart (ook als icoon op het beginscherm)
-- Terugdraaien: 003_klantsessies.down.sql

CREATE TABLE customer_sessions (
  id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id   BIGINT UNSIGNED NOT NULL,
  token_hash    CHAR(64)  NOT NULL,          -- SHA-256 van de cookie; de cookie zelf staat nergens opgeslagen
  expires_at    DATETIME  NOT NULL,
  last_seen_at  DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at    DATETIME  NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_session_hash (token_hash),
  KEY ix_session_customer (customer_id),
  CONSTRAINT fk_session_customer FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
