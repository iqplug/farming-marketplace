-- v15.13 Sign in with Face ID, fingerprint or the phone's screen lock (passkeys / WebAuthn).
CREATE TABLE IF NOT EXISTS passkeys (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  credential_id VARCHAR(255) NOT NULL,        -- base64url, as the browser gives it
  public_key TEXT NOT NULL,                   -- PEM
  alg INT NOT NULL,                           -- -7 ES256, -257 RS256
  sign_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
  name VARCHAR(80) NOT NULL DEFAULT 'Passkey',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  UNIQUE KEY uq_passkeys_cred (credential_id),
  KEY idx_passkeys_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Google, Facebook, Apple and TikTok sign-in: which outside account belongs to which IQP account.
CREATE TABLE IF NOT EXISTS social_logins (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  provider VARCHAR(16) NOT NULL,
  subject VARCHAR(191) NOT NULL,              -- the provider's id for the person
  email VARCHAR(191) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  last_used_at DATETIME NULL,
  UNIQUE KEY uq_social (provider, subject),
  KEY idx_social_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
