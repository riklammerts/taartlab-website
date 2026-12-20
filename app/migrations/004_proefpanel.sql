-- Taartlab Loyalty, migratie 004: proefpanel. Stempels van een panellid tellen pas mee na zijn cijfer.
-- Terugdraaien: 004_proefpanel.down.sql

ALTER TABLE customers
  ADD COLUMN panel     TINYINT(1) NOT NULL DEFAULT 0 AFTER customer_code,  -- 1 = lid van het proefpanel
  ADD COLUMN review_at DATETIME   NULL AFTER panel;                        -- wanneer het cijfer binnenkwam

ALTER TABLE stamps
  ADD COLUMN held TINYINT(1) NOT NULL DEFAULT 0 AFTER reward_id;           -- 1 = wacht op het cijfer van het panellid

CREATE TABLE panel_reviews (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id  BIGINT UNSIGNED NULL,          -- gevuld als de kaartcode bij een klant hoort
  code         VARCHAR(12)  NULL,
  score        TINYINT UNSIGNED NOT NULL,
  taste        VARCHAR(2000) NULL,
  name         VARCHAR(120) NULL,
  email        VARCHAR(190) NULL,
  public_ok    VARCHAR(10)  NULL,            -- mag de reactie geplaatst worden
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_review_customer (customer_id),
  KEY ix_review_code (code),
  CONSTRAINT fk_review_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
