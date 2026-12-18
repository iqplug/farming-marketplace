-- v15.3 Login verification: a code on a new device or every 30 days. By default the code is emailed; a user can use an
-- authenticator app (Google Authenticator and others, TOTP) or, with a confirmed phone, a text message instead.
ALTER TABLE users ADD COLUMN IF NOT EXISTS login_method VARCHAR(8) NOT NULL DEFAULT 'email';
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_enc VARBINARY(160) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS totp_last_step BIGINT NULL;
UPDATE users SET login_method='sms' WHERE sms_2fa=1 AND login_method='email';
CREATE TABLE IF NOT EXISTS trusted_devices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  label VARCHAR(120) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  last_used_at DATETIME NULL,
  UNIQUE KEY uq_td_token (token_hash),
  KEY idx_td_user (user_id, expires_at),
  CONSTRAINT fk_td_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
