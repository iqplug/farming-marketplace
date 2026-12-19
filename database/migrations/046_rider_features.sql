-- v15.7 IQP Rider, features riders know from delivery apps such as Glovo: tips from buyers, rush-hour and daily
-- bonuses (IQP pays them; off until staff set the amounts), booked shifts, a busy-areas map, help chat with IQP staff,
-- licence-expiry reminders, automatic accept, and rider levels (better riders see new deliveries first).

ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS tip DECIMAL(12,2) NOT NULL DEFAULT 0.00;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS tipped_at DATETIME NULL;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS bonus DECIMAL(12,2) NOT NULL DEFAULT 0.00;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS bonus_note VARCHAR(120) NULL;
ALTER TABLE rider_jobs ADD COLUMN IF NOT EXISTS auto_assigned TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE riders ADD COLUMN IF NOT EXISTS auto_accept TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE riders ADD COLUMN IF NOT EXISTS licence_expires DATE NULL;
ALTER TABLE riders ADD COLUMN IF NOT EXISTS licence_alerted VARCHAR(16) NULL;   -- which reminder went last: 30 | 7 | 0

CREATE TABLE IF NOT EXISTS rider_shifts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rider_id INT NOT NULL,
  starts_at DATETIME NOT NULL,                 -- Africa/Lagos time, on the hour, 2-hour slots
  ends_at DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rider_shift (rider_id, starts_at),
  KEY idx_rider_shift_time (starts_at),
  CONSTRAINT fk_rs_rider FOREIGN KEY (rider_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rider_support (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rider_id INT NOT NULL,
  job_id INT NULL,
  from_staff TINYINT(1) NOT NULL DEFAULT 0,
  staff_id INT NULL,
  body VARCHAR(1000) NOT NULL,
  read_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rsup_rider (rider_id, id),
  KEY idx_rsup_unread (from_staff, read_at),
  CONSTRAINT fk_rsup_rider FOREIGN KEY (rider_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- bonus settings start at 0 (off); staff set them in Admin → IQP Riders
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
  ('rider_rush_pct', '0'), ('rider_rush_hours', '07-10,16-19'), ('rider_daily_target', '0'), ('rider_daily_bonus', '0'), ('rider_slot_cap', '0');
