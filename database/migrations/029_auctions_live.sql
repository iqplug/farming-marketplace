-- v12 Later phase: timed auctions on a product lot, and "live now" sessions at Farm World stalls.
CREATE TABLE IF NOT EXISTS `auctions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `qty` INT NOT NULL,                              -- lot size in the product's unit
  `start_price` DECIMAL(12,2) NOT NULL,            -- per unit
  `min_step` DECIMAL(12,2) NOT NULL,
  `ends_at` DATETIME NOT NULL,                     -- moves later when a bid lands in the last 2 minutes
  `status` VARCHAR(10) NOT NULL DEFAULT 'open',    -- open, closing, sold, unsold, cancelled
  `winner_id` INT NULL,
  `win_price` DECIMAL(12,2) NULL,
  `order_id` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `closed_at` DATETIME NULL,
  KEY `idx_auction_product` (`product_id`, `status`),
  KEY `idx_auction_due` (`status`, `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `auction_bids` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `auction_id` INT NOT NULL,
  `buyer_id` INT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,                 -- per unit
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_bid_auction` (`auction_id`, `amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `stall_live` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `stall_id` INT NOT NULL,
  `product_id` INT NULL,
  `note` VARCHAR(160) NOT NULL,
  `video_url` VARCHAR(255) NULL,                   -- YouTube, Facebook, Instagram or TikTok live link
  `started_at` DATETIME NOT NULL,
  `ends_at` DATETIME NOT NULL,
  KEY `idx_live_seller` (`seller_id`, `ends_at`),
  KEY `idx_live_stall` (`stall_id`, `ends_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
