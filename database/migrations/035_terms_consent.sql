-- v14.7: when each person accepted the Terms and Privacy Policy, and which version. Safe to run again.
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `terms_version` VARCHAR(20) NULL DEFAULT NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `terms_accepted_at` DATETIME NULL DEFAULT NULL;
