-- Phase 5: Schema fixes and missing columns
-- Safe to re-run (runner ignores duplicate column/index errors)

ALTER TABLE enquiries ADD COLUMN IF NOT EXISTS status VARCHAR(32) DEFAULT 'new' AFTER message;
ALTER TABLE products ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE categories ADD COLUMN color VARCHAR(32) DEFAULT NULL;

CREATE UNIQUE INDEX uq_wishlist_user_product ON wishlist (user_id, product_id);
CREATE UNIQUE INDEX uq_escrow_order ON escrow_wallets (order_id);
