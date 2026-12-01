-- ============================================================
-- IQPBox v5.7 — Marketplace / B2B split
-- Adds listing_type to products: 'company' = iQP Farms' own produce
-- (shows on main Marketplace); 'b2b' = other farmers' produce
-- (shows on B2B platform, escrow-protected).
-- SAFE & REVERSIBLE. Run once in phpMyAdmin.
-- ============================================================

-- 1) Add the column (default 'company' so existing catalog stays on main site)
ALTER TABLE products
  ADD COLUMN IF NOT EXISTS listing_type VARCHAR(16) NOT NULL DEFAULT 'company' AFTER seller_id;

-- 2) Index for fast filtering per platform
ALTER TABLE products
  ADD INDEX IF NOT EXISTS idx_products_listing (listing_type, status);

-- 3) Any product owned by a seller whose role is 'seller' (external farmer)
--    becomes a B2B listing. iQP's own account keeps 'company'.
--    (Adjust the role check if your company account uses a different role.)
UPDATE products p
JOIN users u ON u.id = p.seller_id
SET p.listing_type = 'b2b'
WHERE u.role = 'seller';

-- ROLLBACK (if ever needed):
--   ALTER TABLE products DROP INDEX idx_products_listing;
--   ALTER TABLE products DROP COLUMN listing_type;
