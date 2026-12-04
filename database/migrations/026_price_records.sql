-- v12 Next phase: researched market prices with their sources (price pages, admin price checks). Safe to re-run.
CREATE TABLE IF NOT EXISTS `price_records` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT NULL,
  `slug` VARCHAR(190) NOT NULL,
  `unit` VARCHAR(20) NOT NULL DEFAULT 'kg',
  `price` DECIMAL(12,2) NOT NULL,
  `confidence` VARCHAR(10) NOT NULL,              -- quoted, derived, listing, estimate, checked (staff market visit)
  `basis` VARCHAR(500) NOT NULL DEFAULT '',
  `source_title` VARCHAR(255) NULL,
  `source_url` VARCHAR(500) NULL,
  `source_date` DATE NULL,
  `region` VARCHAR(80) NULL,
  `recorded_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_price_records_product` (`product_id`, `id`),
  KEY `idx_price_records_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
