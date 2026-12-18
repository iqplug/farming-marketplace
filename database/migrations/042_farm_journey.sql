-- v15.3 Seller farm journey: sellers link their own social media posts (Facebook, Instagram, TikTok, YouTube, X) and
-- profiles; buyers see them on the seller's public page /farm/<id>, from their products and their Farm World stall.
CREATE TABLE IF NOT EXISTS farm_journey_posts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  seller_id INT NOT NULL,
  platform VARCHAR(12) NOT NULL,
  url VARCHAR(500) NOT NULL,
  embed VARCHAR(600) NULL,
  caption VARCHAR(280) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_fjp (seller_id, url(190)),
  KEY idx_fjp_seller (seller_id, id),
  CONSTRAINT fk_fjp_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS farm_social_links (
  seller_id INT NOT NULL,
  platform VARCHAR(12) NOT NULL,
  url VARCHAR(300) NOT NULL,
  PRIMARY KEY (seller_id, platform),
  CONSTRAINT fk_fsl_seller FOREIGN KEY (seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
