-- v15.8 IQP Rider dispatch, the way delivery apps such as Glovo do it: the seller taps "Ready for pickup" when the goods
-- are packed; then riders get the delivery offered one at a time (nearest suitable rider first, 45 s to answer), the
-- search circle widens 5 → 10 → 20 → 40 km, an IQP boost is added after 15 minutes, and after an hour the seller, the
-- buyer and IQP staff are told, and the seller may deliver it themselves (the buyer gets the rider fee back).

ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS ready_at DATETIME NULL;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS offer_rider INT NULL;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS offer_expires DATETIME NULL;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS offers INT NOT NULL DEFAULT 0;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS radius_km DECIMAL(5,1) NOT NULL DEFAULT 5.0;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS open_to_all TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS boost DECIMAL(12,2) NOT NULL DEFAULT 0.00;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS escalated_at DATETIME NULL;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS seller_delivers TINYINT(1) NOT NULL DEFAULT 0;

-- deliveries already waiting when this runs keep working as before: ready, and open to every nearby rider
UPDATE rider_jobs SET ready_at = created_at, open_to_all = 1 WHERE status = 'open' AND ready_at IS NULL;

CREATE TABLE IF NOT EXISTS rider_offers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  job_id INT NOT NULL,
  rider_id INT NOT NULL,
  km DECIMAL(6,1) NULL,
  answer VARCHAR(10) NULL,                 -- accepted | declined | expired | NULL while waiting
  offered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  answered_at DATETIME NULL,
  UNIQUE KEY uq_rider_offer (job_id, rider_id),
  KEY idx_rider_offer_rider (rider_id, offered_at),
  CONSTRAINT fk_ro_job FOREIGN KEY (job_id) REFERENCES rider_jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_ro_rider FOREIGN KEY (rider_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('rider_boost', '200');
