-- 019: NAFDAC numbers checked by an admin before a badge shows; market prices carry their source (stage 1).
ALTER TABLE products
  ADD COLUMN nafdac_no VARCHAR(40) NULL,
  ADD COLUMN nafdac_status VARCHAR(16) NOT NULL DEFAULT 'none';
ALTER TABLE market_prices ADD COLUMN source VARCHAR(120) NULL;
