-- v15.19: every one-time code the site sends (sign-in, phone verification, password reset), so sending can be limited
-- to 3 per phone number or email in any hour, whatever IP asks, and stopped site-wide if it suddenly spikes.
-- Only a keyed hash of the phone number or email is kept, and rows older than two days are deleted.
CREATE TABLE IF NOT EXISTS otp_sends (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  dest_hash CHAR(64) NOT NULL,
  kind VARCHAR(16) NOT NULL,
  channel VARCHAR(8) NOT NULL,
  staff TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dest_time (dest_hash, created_at),
  KEY idx_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
