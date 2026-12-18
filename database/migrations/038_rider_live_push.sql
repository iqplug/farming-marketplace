-- v15.1: live rider tracking for buyers, rider ratings, web push notifications.
-- Tracking uses riders.lat/lng/loc_at (the rider's latest position, sent while they carry a delivery).

CREATE TABLE IF NOT EXISTS rider_ratings (
  job_id INT NOT NULL PRIMARY KEY,
  rider_id INT NOT NULL,
  buyer_id INT NOT NULL,
  stars TINYINT NOT NULL,
  comment VARCHAR(280) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_rr_rider (rider_id, created_at),
  CONSTRAINT fk_rr_job FOREIGN KEY (job_id) REFERENCES rider_jobs(id) ON DELETE CASCADE,
  CONSTRAINT chk_rr_stars CHECK (stars BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS push_subscriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  endpoint VARCHAR(700) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  p256dh VARCHAR(255) NOT NULL,
  auth VARCHAR(64) NOT NULL,
  app VARCHAR(16) NOT NULL DEFAULT 'site',          -- site | rider (which app asked; links open there)
  user_agent VARCHAR(255) NULL,
  fails INT NOT NULL DEFAULT 0,
  last_ok_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_push_endpoint (endpoint_hash),
  KEY idx_push_user (user_id),
  CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Messages waiting to be pushed. Sent right after the page that created them has answered, and by the cron if that failed.
CREATE TABLE IF NOT EXISTS push_queue (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(400) NOT NULL,
  url VARCHAR(500) NULL,
  tag VARCHAR(64) NULL,
  urgency VARCHAR(8) NOT NULL DEFAULT 'normal',
  attempts INT NOT NULL DEFAULT 0,
  sent_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pq_pending (sent_at, attempts)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
