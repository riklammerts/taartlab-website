ALTER TABLE panel_reviews DROP COLUMN site_text, DROP COLUMN site_name, DROP COLUMN site_shown;
DELETE FROM schema_migrations WHERE version = '006_reviews_op_site';
