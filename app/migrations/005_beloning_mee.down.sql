ALTER TABLE rewards DROP FOREIGN KEY fk_reward_reserved, DROP COLUMN reserved_order_id;
DELETE FROM schema_migrations WHERE version = '005_beloning_mee';
