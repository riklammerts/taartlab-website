-- Terugdraaien van 001_basis. LET OP: verwijdert alle loyaliteitsgegevens. Maak eerst een back-up.
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS rate_limits, audit_logs, wallet_devices, wallet_passes, login_tokens,
  marketing_consents, reward_redemptions, stamps, rewards, referrals, orders, customers,
  admin_users, settings;
SET FOREIGN_KEY_CHECKS = 1;
