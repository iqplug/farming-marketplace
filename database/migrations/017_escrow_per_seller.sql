-- 017: one escrow per seller per order (stage 1). Re-runnable: ALTERs are last; on re-run the first ALTER reports
-- "already applied" and the rest of the file is skipped, which is correct because they were all applied together.
CREATE TABLE IF NOT EXISTS wallet_ledger (
  id INT AUTO_INCREMENT PRIMARY KEY, entry_type VARCHAR(12) NOT NULL, order_id INT NOT NULL,
  buyer_id INT NOT NULL, seller_id INT NULL, amount_kobo BIGINT NOT NULL, note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(order_id), INDEX(buyer_id), INDEX(seller_id), INDEX(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_sellers (
  order_id INT NOT NULL,
  seller_id INT NOT NULL,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  shipping DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id, seller_id),
  KEY idx_order_sellers_seller (seller_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO order_sellers (order_id, seller_id, subtotal)
  SELECT order_id, seller_id, SUM(subtotal) FROM order_items WHERE seller_id IS NOT NULL GROUP BY order_id, seller_id;

-- Paid orders that already hold items from more than one seller had their escrow created the old way (all of it to
-- the first seller). Admin -> Escrow lists these for manual review.
INSERT IGNORE INTO app_settings (setting_key, setting_value)
  SELECT 'escrow_review_orders', IFNULL(GROUP_CONCAT(t.order_id ORDER BY t.order_id), '')
  FROM (SELECT oi.order_id FROM order_items oi JOIN orders o ON o.id = oi.order_id
        WHERE o.payment_status = 'paid' AND oi.seller_id IS NOT NULL
        GROUP BY oi.order_id HAVING COUNT(DISTINCT oi.seller_id) > 1) t;

ALTER TABLE orders
  ADD COLUMN paid_manually_by INT NULL,
  ADD COLUMN paid_manually_reason VARCHAR(255) NULL,
  ADD COLUMN paid_manually_ref VARCHAR(120) NULL;
-- Two statements, the drop last: a host that never had uq_escrow_order still gets the new key.
ALTER TABLE escrow_wallets ADD UNIQUE KEY uq_escrow_order_seller (order_id, seller_id);
ALTER TABLE escrow_wallets DROP INDEX uq_escrow_order;
