-- 024: phone numbers across countries, phone verification and sign-in codes by text (v11.3). Safe to re-run.
-- users.country: ISO code (NG, KE, GH ...) used to read local numbers; users.phone is saved in international form (+234...).
-- users.phone_verified_at: when the user confirmed the number with a texted code.
-- users.sms_2fa: 1 = a texted code is asked for at each sign-in (on by default for sellers once their phone is confirmed).
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `country` CHAR(2) NULL DEFAULT NULL AFTER `phone`,
  ADD COLUMN IF NOT EXISTS `phone_verified_at` DATETIME NULL DEFAULT NULL AFTER `country`,
  ADD COLUMN IF NOT EXISTS `sms_2fa` TINYINT(1) NOT NULL DEFAULT 0 AFTER `phone_verified_at`;

-- One-time codes sent by text or email. Only an HMAC of the code is stored; codes expire after 10 minutes and allow 5 tries.
CREATE TABLE IF NOT EXISTS `phone_codes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `purpose` VARCHAR(16) NOT NULL,
  `channel` VARCHAR(8) NOT NULL DEFAULT 'sms',
  `code_hash` CHAR(64) NOT NULL,
  `attempts` TINYINT NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_phone_codes_user` (`user_id`, `purpose`),
  INDEX `idx_phone_codes_phone` (`phone`, `created_at`),
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
