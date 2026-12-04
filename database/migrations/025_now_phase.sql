-- 025 (v12, "Now" phase): seller listing edits, verified reviews, Farm World device reports, health checks. Safe to re-run.

-- Seller edits to a live listing that staff must approve (name, description, category, origin, photo).
-- Price, stock, MOQ and unit change at once and never wait here.
ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `pending_changes` TEXT NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `pending_image` VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `pending_changes_at` DATETIME NULL DEFAULT NULL;

-- Verified reviews: one per order line, only from the buyer of a paid, delivered order.
ALTER TABLE `reviews`
  ADD COLUMN IF NOT EXISTS `order_id` INT NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `order_item_id` INT NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `seller_id` INT NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `photo_path` VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `seller_reply` VARCHAR(500) NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `replied_at` DATETIME NULL DEFAULT NULL,
  ADD COLUMN IF NOT EXISTS `status` VARCHAR(10) NOT NULL DEFAULT 'visible',
  ADD COLUMN IF NOT EXISTS `hidden_reason` VARCHAR(200) NULL DEFAULT NULL;
ALTER TABLE `reviews` ADD UNIQUE INDEX IF NOT EXISTS `uq_reviews_order_item` (`order_item_id`);
ALTER TABLE `reviews` ADD INDEX IF NOT EXISTS `idx_reviews_product` (`product_id`, `status`);
ALTER TABLE `reviews` ADD INDEX IF NOT EXISTS `idx_reviews_seller` (`seller_id`, `status`);

-- Farm World frame rates measured on real visitors' devices (no names, no IP addresses, no exact model).
CREATE TABLE IF NOT EXISTS `world_perf` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `device` VARCHAR(16) NOT NULL,          -- phone, tablet, desktop
  `os` VARCHAR(16) NOT NULL,              -- android, ios, windows, mac, linux, other
  `browser` VARCHAR(16) NOT NULL,         -- chrome, safari, firefox, samsung, edge, other
  `gpu` VARCHAR(80) NOT NULL DEFAULT '',  -- WebGL renderer, shortened
  `cores` TINYINT NULL, `memory_gb` DECIMAL(4,1) NULL,
  `quality` VARCHAR(8) NOT NULL,          -- low, medium, high
  `fps_median` DECIMAL(5,1) NOT NULL, `fps_low` DECIMAL(5,1) NOT NULL,   -- median and 5th percentile over the sample
  `seconds` SMALLINT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_world_perf_time` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Health checks run by cron: last result per check, so an alert is sent once when something breaks and once when it recovers.
CREATE TABLE IF NOT EXISTS `health_checks` (
  `check_key` VARCHAR(40) PRIMARY KEY,
  `status` VARCHAR(8) NOT NULL DEFAULT 'ok',   -- ok, warn, fail
  `detail` VARCHAR(300) NOT NULL DEFAULT '',
  `last_ok_at` DATETIME NULL, `last_fail_at` DATETIME NULL, `alerted_at` DATETIME NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
