-- v12 Next phase: payouts, mobile money and currencies, WhatsApp updates, farm passports, market days, group buying.
-- Safe to re-run (IF NOT EXISTS everywhere).

-- Seller payout accounts (bank or mobile money). Account numbers are needed to pay sellers; only staff and the seller see them.
CREATE TABLE IF NOT EXISTS `seller_payout_accounts` (
  `seller_id` INT PRIMARY KEY,
  `method` VARCHAR(16) NOT NULL DEFAULT 'bank',          -- bank, mobile_money
  `country` CHAR(2) NOT NULL DEFAULT 'NG',
  `currency` CHAR(3) NOT NULL DEFAULT 'NGN',
  `bank_code` VARCHAR(20) NOT NULL,
  `bank_name` VARCHAR(120) NOT NULL,
  `account_number` VARCHAR(20) NOT NULL,
  `account_name` VARCHAR(160) NULL,
  `recipient_code` VARCHAR(64) NULL,
  `auto_payout` TINYINT(1) NOT NULL DEFAULT 0,
  `verified_at` DATETIME NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE `seller_payouts`
  ADD COLUMN IF NOT EXISTS `method` VARCHAR(16) NULL,
  ADD COLUMN IF NOT EXISTS `bank_code` VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS `transfer_code` VARCHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS `failure_reason` VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS `auto` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `seller_payouts` ADD INDEX IF NOT EXISTS `idx_payouts_seller_status` (`seller_id`, `status`);

-- WhatsApp order updates (opt-in per user) and a log of every attempt.
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `whatsapp_opt_in` TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `display_currency` CHAR(3) NULL;
CREATE TABLE IF NOT EXISTS `whatsapp_log` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `to_phone` VARCHAR(20) NOT NULL,
  `template` VARCHAR(64) NOT NULL,
  `status` VARCHAR(10) NOT NULL,                         -- sent, failed, skipped
  `error` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_whatsapp_log_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Farm passports: a code on each bag/batch that buyers scan to see where it came from.
CREATE TABLE IF NOT EXISTS `farm_passports` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `code` VARCHAR(16) NOT NULL,
  `seller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `batch_label` VARCHAR(80) NULL,
  `quantity` DECIMAL(12,2) NOT NULL,
  `unit` VARCHAR(20) NOT NULL,
  `bags` INT NOT NULL DEFAULT 1,
  `farm_location` VARCHAR(160) NOT NULL,
  `harvested_on` DATE NULL,
  `packed_on` DATE NULL,
  `notes` VARCHAR(500) NULL,
  `scans` INT NOT NULL DEFAULT 0,
  `status` VARCHAR(10) NOT NULL DEFAULT 'active',        -- active, withdrawn
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_farm_passports_code` (`code`),
  KEY `idx_farm_passports_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `farm_passport_events` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `passport_id` INT NOT NULL,
  `event` VARCHAR(20) NOT NULL,                          -- created, packed, shipped, delivered, note
  `detail` VARCHAR(255) NULL,
  `order_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_passport_events` (`passport_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Market days in Farm World.
CREATE TABLE IF NOT EXISTS `market_days` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(120) NOT NULL,
  `market_id` INT NOT NULL,
  `starts_at` DATETIME NOT NULL,
  `ends_at` DATETIME NOT NULL,
  `description` VARCHAR(500) NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'scheduled',     -- scheduled, cancelled
  `created_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_market_days_time` (`starts_at`, `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `market_day_sellers` (
  `market_day_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `offer` VARCHAR(160) NULL,
  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`market_day_id`, `seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Group buying: buyers pledge quantities; if the target is reached by the deadline each gets an order at the group price.
CREATE TABLE IF NOT EXISTS `group_buys` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `group_price` DECIMAL(12,2) NOT NULL,
  `target_qty` DECIMAL(12,2) NOT NULL,
  `min_pledge` DECIMAL(12,2) NOT NULL DEFAULT 1,
  `deadline` DATETIME NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'open',          -- open, succeeded, failed, cancelled
  `closed_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_group_buys_product` (`product_id`, `status`),
  KEY `idx_group_buys_deadline` (`status`, `deadline`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `group_buy_pledges` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `group_buy_id` INT NOT NULL,
  `buyer_id` INT NOT NULL,
  `qty` DECIMAL(12,2) NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'pledged',       -- pledged, withdrawn, ordered, lapsed
  `order_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_group_pledge` (`group_buy_id`, `buyer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
