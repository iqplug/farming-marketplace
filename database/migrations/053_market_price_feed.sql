-- 053 (v15.26): market prices imported automatically from the World Bank and WFP. A price that moved a lot is held
-- here for staff to approve or reject; it only reaches market_prices (what the site, the AI assistant and HQ read)
-- once approved. Approved and normal imports go straight into market_prices with their source.
CREATE TABLE IF NOT EXISTS market_price_held (
  id INT AUTO_INCREMENT PRIMARY KEY,
  crop VARCHAR(191) NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  prev_price DECIMAL(12,2) NULL,
  change_pct DECIMAL(8,2) NULL,
  source VARCHAR(120) NOT NULL,
  reason VARCHAR(200) NOT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'held',
  decided_by INT NULL,
  decided_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mph_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
