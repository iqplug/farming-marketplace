-- v15.0 IQP Rider: approved riders pick up from a seller's store or farm and deliver to the buyer.
-- See docs/superpowers/specs/2026-12-18-iqp-rider-design.md
CREATE TABLE IF NOT EXISTS riders (
  user_id INT NOT NULL PRIMARY KEY,
  status VARCHAR(16) NOT NULL DEFAULT 'applied',          -- applied | approved | rejected | suspended
  nin_enc VARBINARY(255) NOT NULL,                         -- NIN encrypted with a key derived from APP_KEY
  nin_last4 CHAR(4) NOT NULL,
  id_photo VARCHAR(64) NOT NULL,                           -- file names in storage/rider/ (served to staff and the rider only)
  selfie VARCHAR(64) NOT NULL,
  vehicle VARCHAR(16) NOT NULL,                            -- bike | tricycle | car | van
  plate VARCHAR(16) NULL,
  state VARCHAR(64) NOT NULL,
  lga VARCHAR(64) NULL,
  online TINYINT(1) NOT NULL DEFAULT 0,
  lat DECIMAL(9,6) NULL, lng DECIMAL(9,6) NULL, loc_at DATETIME NULL,
  reject_reason VARCHAR(255) NULL,
  reviewed_by INT NULL, reviewed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_riders_status (status, online),
  CONSTRAINT fk_riders_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rider_pickup_points (
  seller_id INT NOT NULL PRIMARY KEY,
  lat DECIMAL(9,6) NOT NULL, lng DECIMAL(9,6) NOT NULL,
  address VARCHAR(255) NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_rpp_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rider_jobs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  seller_id INT NOT NULL,
  rider_id INT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'open',             -- open | accepted | picked_up | delivered | dropped | cancelled
  pickup_lat DECIMAL(9,6) NOT NULL, pickup_lng DECIMAL(9,6) NOT NULL,
  pickup_address VARCHAR(255) NOT NULL,
  drop_lat DECIMAL(9,6) NOT NULL, drop_lng DECIMAL(9,6) NOT NULL,
  km DECIMAL(6,1) NOT NULL,
  fee DECIMAL(12,2) NOT NULL,
  accepted_at DATETIME NULL, picked_up_at DATETIME NULL, delivered_at DATETIME NULL,
  earned_at DATETIME NULL, cancelled_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rider_job (order_id, seller_id),
  KEY idx_rider_jobs_status (status),
  KEY idx_rider_jobs_rider (rider_id, status),
  CONSTRAINT fk_rj_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_rj_seller FOREIGN KEY (seller_id) REFERENCES users(id),
  CONSTRAINT fk_rj_rider FOREIGN KEY (rider_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rider_code_tries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  job_id INT NOT NULL, ok TINYINT(1) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rct (job_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE orders ADD COLUMN IF NOT EXISTS drop_lat DECIMAL(9,6) NULL DEFAULT NULL;
ALTER TABLE orders ADD COLUMN IF NOT EXISTS drop_lng DECIMAL(9,6) NULL DEFAULT NULL;

-- Placeholder rates: an admin must review them in Admin → Riders before launch.
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
  ('rider_base_fee', '800'), ('rider_per_km', '150'), ('rider_max_km', '50'),
  ('rider_road_factor', '1.3'), ('rider_max_active', '3');
