-- v15.2 "I'll collect it myself": the buyer collects from the seller's pickup point. While they are on their way they can
-- share their phone's position; the seller sees them coming on the order page and in Farm World. Free (no fee).
CREATE TABLE IF NOT EXISTS self_pickups (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  seller_id INT NOT NULL,
  buyer_id INT NOT NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'waiting',        -- waiting | on_way | collected | cancelled
  pickup_lat DECIMAL(9,6) NOT NULL, pickup_lng DECIMAL(9,6) NOT NULL,
  pickup_address VARCHAR(255) NOT NULL,
  lat DECIMAL(9,6) NULL, lng DECIMAL(9,6) NULL, loc_at DATETIME NULL,
  started_at DATETIME NULL, collected_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_self_pickup (order_id, seller_id),
  KEY idx_sp_seller (seller_id, status),
  CONSTRAINT fk_sp_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_sp_seller FOREIGN KEY (seller_id) REFERENCES users(id),
  CONSTRAINT fk_sp_buyer FOREIGN KEY (buyer_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
