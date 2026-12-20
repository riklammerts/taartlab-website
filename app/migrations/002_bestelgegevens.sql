-- Taartlab Loyalty, migratie 002: bezorggegevens van het bestelformulier bij de bestelling bewaren
-- Terugdraaien: 002_bestelgegevens.down.sql

ALTER TABLE orders
  ADD COLUMN delivery_method  VARCHAR(80)  NULL AFTER delivery_cents,
  ADD COLUMN delivery_moment  VARCHAR(40)  NULL AFTER delivery_method,
  ADD COLUMN delivery_address VARCHAR(120) NULL AFTER delivery_moment,
  ADD COLUMN customer_phone   VARCHAR(25)  NULL AFTER customer_email;
