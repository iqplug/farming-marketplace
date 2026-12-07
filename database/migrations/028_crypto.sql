-- v12 Later phase: ForgeLayer stablecoin payments (USDT/USDC). One row per deposit address issued for an order.
CREATE TABLE IF NOT EXISTS `crypto_payments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `buyer_id` INT NOT NULL,
  `chain` VARCHAR(16) NOT NULL,                 -- ethereum, bsc, tron
  `symbol` VARCHAR(10) NOT NULL,                -- USDT, USDC
  `token_contract` VARCHAR(80) NOT NULL,
  `address` VARCHAR(100) NOT NULL,              -- lowercase for 0x addresses
  `address_id` VARCHAR(64) NULL,
  `amount_expected` DECIMAL(20,6) NOT NULL,     -- token units
  `amount_received` DECIMAL(20,6) NOT NULL DEFAULT 0,
  `naira` DECIMAL(14,2) NOT NULL,
  `usd_rate` DECIMAL(14,4) NOT NULL,            -- naira per dollar used for the quote
  `expires_at` DATETIME NOT NULL,
  `status` VARCHAR(12) NOT NULL DEFAULT 'pending',   -- pending, partial, paid, late_review, expired
  `tx_hash` VARCHAR(120) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_crypto_address` (`address`),
  KEY `idx_crypto_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `crypto_deposits` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `crypto_payment_id` INT NULL,
  `tx_hash` VARCHAR(120) NOT NULL,
  `address` VARCHAR(100) NOT NULL,
  `asset` VARCHAR(80) NULL,
  `amount` DECIMAL(20,6) NOT NULL,
  `result` VARCHAR(24) NOT NULL,                -- counted, paid, partial, asset_mismatch, unknown_address, late_review, duplicate_payment
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_crypto_tx` (`tx_hash`, `address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
