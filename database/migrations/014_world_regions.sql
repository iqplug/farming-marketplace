-- Farm World v3 Phase 3: states/provinces of every African country, city→state link, market verification and map data fields.
CREATE TABLE IF NOT EXISTS world_regions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  cc CHAR(2) NOT NULL,
  code VARCHAR(12) NOT NULL,
  name VARCHAR(100) NOT NULL,
  type VARCHAR(40) NOT NULL DEFAULT 'State',
  lat DECIMAL(8,4) NOT NULL DEFAULT 0,
  lng DECIMAL(8,4) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_region (code),
  KEY idx_region_cc (cc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- ALTERs last (a re-run stops at the first one with 1060, after the CREATE above ran)
ALTER TABLE world_cities ADD COLUMN region_code VARCHAR(12) DEFAULT NULL;
ALTER TABLE world_markets ADD COLUMN verified TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE world_markets ADD COLUMN source VARCHAR(40) NOT NULL DEFAULT 'curated';
ALTER TABLE world_markets ADD COLUMN osm_id BIGINT DEFAULT NULL;
ALTER TABLE world_markets ADD COLUMN lat DECIMAL(9,6) DEFAULT NULL;
ALTER TABLE world_markets ADD COLUMN lng DECIMAL(9,6) DEFAULT NULL;
