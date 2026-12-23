-- Taartlab, migratie 006: reacties uit het proefpanel kunnen (met toestemming) op de website getoond worden
-- Terugdraaien: 006_reviews_op_site.down.sql

ALTER TABLE panel_reviews
  ADD COLUMN site_shown TINYINT(1) NOT NULL DEFAULT 0 AFTER public_ok,
  ADD COLUMN site_name  VARCHAR(40)  NULL AFTER site_shown,
  ADD COLUMN site_text  VARCHAR(400) NULL AFTER site_name;
