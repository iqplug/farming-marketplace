-- 016: security (stage 1). Re-runnable.
CREATE TABLE IF NOT EXISTS rate_limits (
  bucket VARCHAR(64) NOT NULL,
  key_hash CHAR(64) NOT NULL,
  window_start INT NOT NULL,
  hits INT NOT NULL DEFAULT 0,
  PRIMARY KEY (bucket, key_hash, window_start),
  KEY idx_rate_limits_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS user_2fa (
  user_id INT NOT NULL PRIMARY KEY,
  secret_enc VARBINARY(255) NOT NULL,
  confirmed_at DATETIME NULL,
  backup_codes_json TEXT NULL,
  email_code_hash CHAR(64) NULL,
  email_code_expires INT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('admin_2fa_required', '1');
