-- Farm World v3 Phase 2: payment intents, webhook event log, wallet transactions, paid ads (rate card, booking holds,
-- sponsored search, featured stalls), ad click attribution. Idempotent: install_db.php tolerates re-runs (1050/1060/1061).

CREATE TABLE IF NOT EXISTS payment_intents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reference VARCHAR(64) NOT NULL,
  gateway VARCHAR(20) NOT NULL,
  purpose VARCHAR(16) NOT NULL,
  target_id INT NOT NULL DEFAULT 0,
  user_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'NGN',
  status VARCHAR(12) NOT NULL DEFAULT 'pending',
  gateway_txn VARCHAR(64) DEFAULT NULL,
  return_to VARCHAR(255) DEFAULT NULL,
  meta TEXT DEFAULT NULL,
  attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  paid_at DATETIME DEFAULT NULL,
  UNIQUE KEY uq_intent_ref (reference),
  KEY idx_intent_status (status, created_at),
  KEY idx_intent_target (purpose, target_id),
  KEY idx_intent_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  gateway VARCHAR(20) NOT NULL,
  event_key VARCHAR(128) NOT NULL,
  event_type VARCHAR(64) DEFAULT NULL,
  reference VARCHAR(64) DEFAULT NULL,
  signature_ok TINYINT(1) NOT NULL DEFAULT 0,
  result VARCHAR(40) DEFAULT NULL,
  payload MEDIUMTEXT,
  received_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_event (gateway, event_key),
  KEY idx_event_ref (reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wallet_transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  kind VARCHAR(20) NOT NULL,
  reference VARCHAR(64) NOT NULL,
  note VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wallet_ref (reference, kind),
  KEY idx_wallet_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ad_rates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  placement VARCHAR(20) NOT NULL,
  tier VARCHAR(10) NOT NULL DEFAULT 'standard',
  label VARCHAR(80) NOT NULL,
  price_per_day DECIMAL(12,2) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  is_placeholder TINYINT(1) NOT NULL DEFAULT 1,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rate (placement, tier)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- PLACEHOLDER prices (naira per day). They are flagged is_placeholder=1 and shown as such in admin until an admin saves real prices.
INSERT IGNORE INTO ad_rates (placement, tier, label, price_per_day) VALUES
  ('billboard', 'standard', 'Roadside billboard (outer slots)', 1500.00),
  ('billboard', 'prime',    'Roadside billboard (prime slots by the market gate)', 2500.00),
  ('featured',  'standard', 'Featured stall (gold marker, top of the market list)', 1000.00),
  ('sponsored', 'standard', 'Sponsored search result (labelled "Sponsored")', 800.00);


CREATE TABLE IF NOT EXISTS world_promos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(12) NOT NULL,
  seller_id INT NOT NULL,
  stall_id INT NOT NULL,
  product_id INT DEFAULT NULL,
  city_id INT NOT NULL,
  days TINYINT NOT NULL DEFAULT 7,
  price_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  status VARCHAR(16) NOT NULL DEFAULT 'pending_payment',
  pay_status VARCHAR(12) NOT NULL DEFAULT 'unpaid',
  hold_until DATETIME DEFAULT NULL,
  starts_at DATETIME DEFAULT NULL,
  ends_at DATETIME DEFAULT NULL,
  impressions INT NOT NULL DEFAULT 0,
  clicks INT NOT NULL DEFAULT 0,
  paid_ref VARCHAR(64) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_promo_live (city_id, kind, status, ends_at),
  KEY idx_promo_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ad_clicks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ad_kind VARCHAR(10) NOT NULL,
  ad_id INT NOT NULL,
  seller_id INT NOT NULL,
  user_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_click_ad (ad_kind, ad_id),
  KEY idx_click_user (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT, updated_by INT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('ads_vat_percent', '7.5');

-- ALTERs last: on a re-run the first one stops this file with 1060 (tolerated), after everything above has already run.
ALTER TABLE world_billboards MODIFY status VARCHAR(20) NOT NULL DEFAULT 'live';
ALTER TABLE world_billboards ADD COLUMN price_total DECIMAL(12,2) NOT NULL DEFAULT 0;
ALTER TABLE world_billboards ADD COLUMN pay_status VARCHAR(12) NOT NULL DEFAULT 'free';
ALTER TABLE world_billboards ADD COLUMN hold_until DATETIME DEFAULT NULL;
ALTER TABLE world_billboards ADD COLUMN days TINYINT NOT NULL DEFAULT 7;
ALTER TABLE world_billboards ADD COLUMN paid_ref VARCHAR(64) DEFAULT NULL;

