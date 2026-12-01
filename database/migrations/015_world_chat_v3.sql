-- Farm World v3 Phase 4: private messages with sellers (ephemeral), chat reports, blocks, chat bans, per-day stall insights, weather cache.
CREATE TABLE IF NOT EXISTS world_dm (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  a_user INT NOT NULL,
  b_user INT NOT NULL,
  sender INT NOT NULL,
  body VARCHAR(240) NOT NULL,
  stall_id INT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME DEFAULT NULL,
  KEY idx_dm_pair (a_user, b_user, id),
  KEY idx_dm_b (b_user, id),
  KEY idx_dm_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS world_chat_reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(8) NOT NULL,
  message_id BIGINT NOT NULL,
  author_id INT NOT NULL,
  author_name VARCHAR(40) NOT NULL,
  body VARCHAR(240) NOT NULL,
  sent_at DATETIME NOT NULL,
  reporter_id INT NOT NULL,
  reason VARCHAR(120) DEFAULT NULL,
  status VARCHAR(12) NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_report (kind, message_id, reporter_id),
  KEY idx_report_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS world_blocks (
  user_id INT NOT NULL,
  blocked_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, blocked_id),
  KEY idx_blocked (blocked_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS world_chat_bans (
  user_id INT PRIMARY KEY,
  until_at DATETIME NOT NULL,
  reason VARCHAR(120) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS world_stall_daily (
  stall_id INT NOT NULL,
  day DATE NOT NULL,
  visits INT NOT NULL DEFAULT 0,
  chats INT NOT NULL DEFAULT 0,
  offers INT NOT NULL DEFAULT 0,
  PRIMARY KEY (stall_id, day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS world_weather (
  city_id INT PRIMARY KEY,
  data TEXT NOT NULL,
  fetched_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT, updated_by INT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('chat_blocklist', ''), ('chat_fade_seconds', '60'), ('chat_keep_minutes', '15');
