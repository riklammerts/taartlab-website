-- Taartlab Loyalty, migratie 001: basisschema
-- MariaDB 10.4+ / MySQL 8. Alle tijden in UTC. Geld in centen.
-- Terugdraaien: 001_basis.down.sql (verwijdert alle tabellen en dus alle gegevens; eerst een back-up maken).

CREATE TABLE settings (
  name        VARCHAR(64)  NOT NULL PRIMARY KEY,
  value       VARCHAR(255) NOT NULL,
  updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (name, value) VALUES
  ('stamps_per_reward', '5'),
  ('reward_valid_days', '183'),
  ('reward_description', '1 gratis taartpunt');

CREATE TABLE admin_users (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email          VARCHAR(190) NOT NULL,
  password_hash  VARCHAR(255) NOT NULL,
  totp_secret    VARCHAR(64)  NOT NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_login_at  DATETIME     NULL,
  UNIQUE KEY uq_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  public_id          CHAR(32)     NOT NULL,          -- 128 bits willekeurig, voor QR en Wallet; nooit de kaartcode
  customer_code      VARCHAR(12)  NULL,              -- kaartcode, bijvoorbeeld 001-RHSW
  email              VARCHAR(190) NULL,
  email_norm         VARCHAR(190) NULL,              -- kleine letters, zonder spaties
  email_verified_at  DATETIME     NULL,
  name               VARCHAR(120) NOT NULL,
  phone              VARCHAR(30)  NULL,
  status             VARCHAR(20)  NOT NULL DEFAULT 'actief',   -- actief, geblokkeerd, geanonimiseerd
  note               VARCHAR(255) NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at         DATETIME     NULL,
  UNIQUE KEY uq_customer_public (public_id),
  UNIQUE KEY uq_customer_code (customer_code),
  UNIQUE KEY uq_customer_email (email_norm),
  KEY ix_customer_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE orders (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_no        VARCHAR(20)  NOT NULL,             -- TL-2027-0001
  customer_id     BIGINT UNSIGNED NULL,              -- leeg zolang de koppeling onzeker is
  delivery_date   DATE         NULL,
  product         VARCHAR(20)  NOT NULL,             -- hele, halve
  quantity        SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  amount_cents    INT UNSIGNED NOT NULL DEFAULT 0,   -- totaal incl. btw, zonder bezorging
  delivery_cents  INT UNSIGNED NOT NULL DEFAULT 0,
  price_type      VARCHAR(20)  NOT NULL DEFAULT 'normaal',   -- normaal, familie, promo
  status          VARCHAR(20)  NOT NULL DEFAULT 'aangemaakt', -- aangemaakt, betaald, geannuleerd
  payment_method  VARCHAR(20)  NULL,                 -- betaalverzoek, contant
  paid_at         DATETIME     NULL,
  cancelled_at    DATETIME     NULL,
  referral_code   VARCHAR(12)  NULL,                 -- code uit de link bestellen.html?code=
  own_code        TINYINT(1)   NOT NULL DEFAULT 0,   -- 1 als de klant met eigen code bestelde (eigen=1)
  source          VARCHAR(20)  NOT NULL DEFAULT 'formulier', -- formulier, beheer, import
  customer_name   VARCHAR(120) NULL,                 -- zoals ingevuld, ook als customer_id nog leeg is
  customer_email  VARCHAR(190) NULL,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_order_no (order_no),
  KEY ix_order_customer (customer_id),
  KEY ix_order_status (status, delivery_date),
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE referrals (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  referrer_id     BIGINT UNSIGNED NOT NULL,
  referred_id     BIGINT UNSIGNED NOT NULL,
  first_order_id  BIGINT UNSIGNED NULL,
  status          VARCHAR(20) NOT NULL DEFAULT 'open',      -- open, beloond, ongeldig
  created_at      DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_referral_referred (referred_id),            -- iemand kan maar door een persoon aangebracht zijn
  KEY ix_referral_referrer (referrer_id),
  CONSTRAINT fk_ref_referrer FOREIGN KEY (referrer_id) REFERENCES customers (id),
  CONSTRAINT fk_ref_referred FOREIGN KEY (referred_id) REFERENCES customers (id),
  CONSTRAINT fk_ref_order FOREIGN KEY (first_order_id) REFERENCES orders (id),
  CONSTRAINT ck_ref_not_self CHECK (referrer_id <> referred_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE rewards (
  id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id         BIGINT UNSIGNED NOT NULL,
  type                VARCHAR(30)  NOT NULL,   -- stempelkaart, proefpanel, verwijzing_verwijzer, verwijzing_nieuw, bedankje, handmatig
  status              VARCHAR(20)  NOT NULL DEFAULT 'beschikbaar', -- beschikbaar, verzilverd, vervallen, ingetrokken
  description         VARCHAR(120) NOT NULL DEFAULT '1 gratis taartpunt',
  reason              VARCHAR(255) NOT NULL,
  source_order_id     BIGINT UNSIGNED NULL,
  source_referral_id  BIGINT UNSIGNED NULL,
  expires_at          DATETIME     NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ix_reward_customer (customer_id, status),
  -- een verwijzing levert per kant maar een beloning op
  UNIQUE KEY uq_reward_referral (source_referral_id, type),
  CONSTRAINT fk_reward_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_reward_order FOREIGN KEY (source_order_id) REFERENCES orders (id),
  CONSTRAINT fk_reward_referral FOREIGN KEY (source_referral_id) REFERENCES referrals (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stamps (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id  BIGINT UNSIGNED NOT NULL,
  order_id     BIGINT UNSIGNED NULL,        -- leeg alleen bij een startstempel uit de import of een correctie
  reward_id    BIGINT UNSIGNED NULL,        -- gevuld zodra deze stempel in een beloning is omgezet
  source       VARCHAR(20)  NOT NULL DEFAULT 'bestelling', -- bestelling, import, correctie
  note         VARCHAR(255) NULL,
  voided_at    DATETIME     NULL,
  void_reason  VARCHAR(255) NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_stamp_order (order_id),    -- een bestelling geeft nooit twee stempels
  KEY ix_stamp_open (customer_id, reward_id, voided_at),
  CONSTRAINT fk_stamp_customer FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT fk_stamp_order FOREIGN KEY (order_id) REFERENCES orders (id),
  CONSTRAINT fk_stamp_reward FOREIGN KEY (reward_id) REFERENCES rewards (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reward_redemptions (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reward_id    BIGINT UNSIGNED NOT NULL,
  order_id     BIGINT UNSIGNED NULL,
  admin_id     INT UNSIGNED    NULL,
  redeemed_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_redemption_reward (reward_id), -- een beloning wordt maar een keer verzilverd
  CONSTRAINT fk_red_reward FOREIGN KEY (reward_id) REFERENCES rewards (id),
  CONSTRAINT fk_red_order FOREIGN KEY (order_id) REFERENCES orders (id),
  CONSTRAINT fk_red_admin FOREIGN KEY (admin_id) REFERENCES admin_users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE marketing_consents (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id  BIGINT UNSIGNED NOT NULL,
  given        TINYINT(1)  NOT NULL,       -- 1 gegeven, 0 ingetrokken
  source       VARCHAR(40) NOT NULL,       -- kaartaanmelding, proefpanel, beheer
  recorded_at  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_consent_customer (customer_id, recorded_at),
  CONSTRAINT fk_consent_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_tokens (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id  BIGINT UNSIGNED NOT NULL,
  token_hash   CHAR(64)    NOT NULL,       -- SHA-256 van de token; de token zelf wordt nooit opgeslagen
  expires_at   DATETIME    NOT NULL,
  used_at      DATETIME    NULL,
  created_at   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_token_hash (token_hash),
  KEY ix_token_customer (customer_id, created_at),
  CONSTRAINT fk_token_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wallet_passes (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id  BIGINT UNSIGNED NOT NULL,
  platform     VARCHAR(10)  NOT NULL,      -- google, apple
  serial       VARCHAR(64)  NOT NULL,
  auth_hash    CHAR(64)     NULL,          -- alleen voor Apple: hash van het authenticatietoken
  status       VARCHAR(20)  NOT NULL DEFAULT 'actief', -- actief, geblokkeerd
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pass_serial (platform, serial),
  KEY ix_pass_customer (customer_id),
  CONSTRAINT fk_pass_customer FOREIGN KEY (customer_id) REFERENCES customers (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE wallet_devices (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  pass_id     BIGINT UNSIGNED NOT NULL,
  device_id   VARCHAR(128) NOT NULL,
  push_token  VARCHAR(255) NOT NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_device_pass (pass_id, device_id),
  CONSTRAINT fk_device_pass FOREIGN KEY (pass_id) REFERENCES wallet_passes (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_logs (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT UNSIGNED NULL,           -- leeg bij acties van het systeem of de klant zelf
  action      VARCHAR(40)  NOT NULL,
  entity      VARCHAR(30)  NOT NULL,
  entity_id   BIGINT UNSIGNED NULL,
  reason      VARCHAR(255) NULL,
  created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_audit_entity (entity, entity_id),
  KEY ix_audit_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remmen op inloglinks en beheerlogin; sleutel is een hash, geen e-mail of IP in leesbare vorm
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket        CHAR(64) NOT NULL PRIMARY KEY,
  window_start  DATETIME NOT NULL,
  hits          INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
