-- v13 Phase B: shop with a friend (a shared list both can add to; each person pays only their own part).
CREATE TABLE IF NOT EXISTS `shared_carts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `owner_id` INT NOT NULL,
  `token_hash` CHAR(64) NOT NULL,               -- the invite token is shown once and kept only as a hash
  `invite_expires_at` DATETIME NOT NULL,        -- joining works for 1 hour
  `expires_at` DATETIME NOT NULL,               -- the shared list lasts 24 hours
  `revoked_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_shared_token` (`token_hash`),
  KEY `idx_shared_owner` (`owner_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `shared_cart_members` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `cart_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_shared_member` (`cart_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `shared_cart_items` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `cart_id` INT NOT NULL,
  `user_id` INT NOT NULL,                       -- whose item it is: each person pays for their own
  `product_id` INT NOT NULL,
  `qty` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_shared_item` (`cart_id`, `user_id`, `product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
