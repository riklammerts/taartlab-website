DROP TABLE panel_reviews;
ALTER TABLE stamps DROP COLUMN held;
ALTER TABLE customers DROP COLUMN review_at, DROP COLUMN panel;
DELETE FROM schema_migrations WHERE version = '004_proefpanel';
