ALTER TABLE orders DROP COLUMN delivery_method, DROP COLUMN delivery_moment, DROP COLUMN delivery_address, DROP COLUMN customer_phone;
DELETE FROM schema_migrations WHERE version = '002_bestelgegevens';
