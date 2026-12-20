-- Taartlab Loyalty, migratie 005: een beschikbare beloning gaat automatisch mee met de volgende bestelling
-- Terugdraaien: 005_beloning_mee.down.sql

ALTER TABLE rewards
  ADD COLUMN reserved_order_id BIGINT UNSIGNED NULL AFTER source_referral_id,
  ADD CONSTRAINT fk_reward_reserved FOREIGN KEY (reserved_order_id) REFERENCES orders (id);
