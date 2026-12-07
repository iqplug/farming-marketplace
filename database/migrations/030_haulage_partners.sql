-- v12 Later phase: haulage board, partner requests (pay later, cash advance, storage, inspection),
-- identity checks, and keys for the read-only partner API.
CREATE TABLE IF NOT EXISTS `haulage_loads` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `poster_id` INT NOT NULL,
  `from_place` VARCHAR(80) NOT NULL,
  `to_place` VARCHAR(80) NOT NULL,
  `cargo` VARCHAR(160) NOT NULL,
  `weight_kg` INT NOT NULL,
  `pickup_date` DATE NOT NULL,
  `budget` DECIMAL(12,2) NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'open',    -- open, booked, cancelled, expired
  `accepted_quote_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_load_status` (`status`, `pickup_date`),
  KEY `idx_load_poster` (`poster_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `haulage_quotes` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `load_id` INT NOT NULL,
  `hauler_id` INT NOT NULL,
  `price` DECIMAL(12,2) NOT NULL,
  `vehicle` VARCHAR(60) NOT NULL,
  `note` VARCHAR(200) NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'offered', -- offered, accepted, declined, withdrawn
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_quote` (`load_id`, `hauler_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `partner_requests` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `kind` VARCHAR(16) NOT NULL,                     -- pay_later, cash_advance, storage, inspection
  `user_id` INT NOT NULL,
  `order_id` INT NULL,
  `amount` DECIMAL(14,2) NULL,
  `details_json` TEXT NULL,
  `partner` VARCHAR(80) NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'sent',    -- sent, approved, declined, done, withdrawn
  `staff_note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_partner_user` (`user_id`, `kind`),
  KEY `idx_partner_status` (`kind`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `identity_checks` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `id_type` VARCHAR(8) NOT NULL,                   -- nin, bvn
  `id_last4` CHAR(4) NOT NULL,                     -- the full number is never stored
  `result` VARCHAR(12) NOT NULL,                   -- match, no_match, error
  `name_score` TINYINT NULL,
  `provider` VARCHAR(20) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_idcheck_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `api_keys` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(80) NOT NULL,
  `key_prefix` CHAR(8) NOT NULL,
  `key_hash` CHAR(64) NOT NULL,                    -- sha256 of the key; the key is shown once
  `scopes` VARCHAR(120) NOT NULL DEFAULT 'products,prices',
  `created_by` INT NOT NULL,
  `last_used_at` DATETIME NULL,
  `revoked_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_api_key_hash` (`key_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
