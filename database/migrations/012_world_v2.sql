-- Farm World v2: seller shop customisation, billboard/ad space, ad metrics, emotes. Idempotent (re-run safe).
ALTER TABLE world_stalls ADD COLUMN tagline VARCHAR(100) DEFAULT NULL;
ALTER TABLE world_stalls ADD COLUMN theme TINYINT NOT NULL DEFAULT 0;
ALTER TABLE world_stalls ADD COLUMN banner_path VARCHAR(255) DEFAULT NULL;
ALTER TABLE world_stalls ADD COLUMN banner_status VARCHAR(12) NOT NULL DEFAULT 'none';
ALTER TABLE world_stalls ADD COLUMN featured_product_id INT DEFAULT NULL;
ALTER TABLE world_stalls ADD COLUMN visits INT NOT NULL DEFAULT 0;
ALTER TABLE world_presence ADD COLUMN emote TINYINT NOT NULL DEFAULT 0;
ALTER TABLE world_presence ADD COLUMN emote_at TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE world_presence ADD COLUMN mv TINYINT NOT NULL DEFAULT 0;
CREATE TABLE IF NOT EXISTS world_billboards (
  id INT AUTO_INCREMENT PRIMARY KEY,
  market_id INT NOT NULL,
  slot TINYINT NOT NULL,
  seller_id INT NOT NULL,
  headline VARCHAR(70) NOT NULL,
  body VARCHAR(140) DEFAULT NULL,
  image_path VARCHAR(255) DEFAULT NULL,
  image_status VARCHAR(12) NOT NULL DEFAULT 'none',
  product_id INT DEFAULT NULL,
  theme TINYINT NOT NULL DEFAULT 0,
  status VARCHAR(12) NOT NULL DEFAULT 'live',
  ends_at DATETIME NOT NULL,
  impressions INT NOT NULL DEFAULT 0,
  clicks INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_board_slot (market_id, slot),
  KEY idx_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
