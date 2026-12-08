-- v13 Phase A + measurement: Farm World events, proof of handover, quality grades, saved baskets, low-stock alerts,
-- agents who sell for farmers without smartphones, and each user's language.
CREATE TABLE IF NOT EXISTS `world_events` (
  `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
  `session` CHAR(16) NOT NULL,                   -- random id kept 30 days in the browser; no IP addresses stored
  `user_id` INT NULL,
  `city_id` INT NULL,
  `event` VARCHAR(20) NOT NULL,                  -- world_enter, stall_open, product_view, add_to_cart, bid, pledge, quote, board_tap, live_view, shared_cart
  `target_id` INT NULL,
  `source` VARCHAR(8) NOT NULL DEFAULT 'world',  -- world or site
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_we_event` (`event`, `created_at`),
  KEY `idx_we_user` (`user_id`, `event`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `order_handover` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `method` VARCHAR(10) NOT NULL,                 -- code, photo_only
  `photo` VARCHAR(255) NULL,
  `lat` DECIMAL(9,6) NULL,
  `lng` DECIMAL(9,6) NULL,
  `accuracy_m` INT NULL,
  `by_user_id` INT NOT NULL,
  `confirmed_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_handover` (`order_id`, `seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `handover_tries` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `ok` TINYINT(1) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_ht` (`order_id`, `seller_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `quality_guides` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `category_id` INT NOT NULL,
  `grade` CHAR(1) NOT NULL,                      -- A, B, C
  `description` VARCHAR(300) NOT NULL,
  `source` VARCHAR(255) NULL,
  `approved_by` INT NOT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_guide` (`category_id`, `grade`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `order_item_grades` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_item_id` INT NOT NULL,
  `seller_id` INT NOT NULL,
  `grade` CHAR(1) NOT NULL,
  `photos_json` TEXT NULL,
  `graded_by` INT NOT NULL,
  `role` VARCHAR(10) NOT NULL,                   -- seller, inspector
  `disputed` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_grade_item` (`order_item_id`),
  KEY `idx_grade_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `saved_baskets` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `buyer_id` INT NOT NULL,
  `name` VARCHAR(60) NOT NULL,
  `schedule` VARCHAR(10) NOT NULL DEFAULT 'none', -- none, weekly, biweekly
  `next_run_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_basket_buyer` (`buyer_id`),
  KEY `idx_basket_due` (`schedule`, `next_run_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `saved_basket_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `basket_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `qty` INT NOT NULL,
  `price_when_saved` DECIMAL(14,2) NOT NULL,
  UNIQUE KEY `uq_basket_item` (`basket_id`, `product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE `products` ADD COLUMN IF NOT EXISTS `low_stock_level` INT NULL;
ALTER TABLE `products` ADD COLUMN IF NOT EXISTS `low_stock_alerted_at` DATETIME NULL;
ALTER TABLE `products` ADD COLUMN IF NOT EXISTS `listed_by_agent` INT NULL;
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `lang` VARCHAR(5) NULL;
CREATE TABLE IF NOT EXISTS `agents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `area` VARCHAR(120) NOT NULL,
  `commission_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(10) NOT NULL DEFAULT 'pending', -- pending, approved, suspended
  `approved_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_agent_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `agent_farmers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `agent_id` INT NOT NULL,
  `farmer_id` INT NOT NULL,
  `village` VARCHAR(80) NOT NULL,
  `lga` VARCHAR(80) NOT NULL,
  `state` VARCHAR(40) NOT NULL,
  `consent_at` DATETIME NOT NULL,
  `consent_text` VARCHAR(300) NOT NULL,
  `ended_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_agent_farmer` (`farmer_id`),
  KEY `idx_af_agent` (`agent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
