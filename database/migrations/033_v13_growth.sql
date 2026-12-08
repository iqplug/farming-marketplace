-- v13 Phase C: farm visit, cooperatives, diaspora gifting, harvest calendar, export readiness.
CREATE TABLE IF NOT EXISTS `farm_profiles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `state` VARCHAR(40) NOT NULL,
  `lga` VARCHAR(80) NOT NULL,                    -- never an exact address
  `crops` VARCHAR(200) NOT NULL,
  `harvest_months` VARCHAR(40) NOT NULL DEFAULT '', -- comma list of 1-12
  `about` VARCHAR(600) NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_farm_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `farm_photos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `path` VARCHAR(255) NOT NULL,
  `caption` VARCHAR(120) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_farm_photo_seller` (`seller_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `cooperatives` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `state` VARCHAR(40) NOT NULL,
  `admin_user_id` INT NOT NULL,                  -- the member who runs it; their stall is the cooperative hall
  `registration_no` VARCHAR(60) NULL,
  `verified_at` DATETIME NULL,
  `verified_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_coop_admin` (`admin_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `cooperative_members` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `cooperative_id` INT NOT NULL,
  `user_id` INT NOT NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'pending', -- pending, approved, left
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_coop_member` (`user_id`),       -- a farmer belongs to one cooperative at a time
  KEY `idx_coop_members` (`cooperative_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `gift_orders` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL,
  `giver_id` INT NOT NULL,
  `recipient_name` VARCHAR(80) NOT NULL,
  `recipient_phone` VARCHAR(20) NOT NULL,
  `message` VARCHAR(300) NULL,
  `notified_at` DATETIME NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_gift_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `harvest_calendar` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `crop` VARCHAR(60) NOT NULL,
  `keywords` VARCHAR(200) NOT NULL,              -- comma list matched against product names
  `region` VARCHAR(80) NOT NULL,
  `months` VARCHAR(40) NOT NULL,                 -- comma list of 1-12
  `source_title` VARCHAR(200) NOT NULL,
  `source_url` VARCHAR(255) NOT NULL,
  `added_by` INT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_harvest` (`crop`, `region`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- Seed: only what FAO GIEWS country briefs for Nigeria state; staff add more in Admin → Harvest calendar.
INSERT IGNORE INTO `harvest_calendar` (crop, keywords, region, months, source_title, source_url) VALUES
 ('Maize (main season)', 'maize,corn', 'Southern Nigeria', '6,7,8', 'FAO GIEWS Country Brief Nigeria: main season maize harvested between June and August', 'https://cb.apps.fao.org/country.jsp?code=NGA'),
 ('Millet', 'millet', 'Northern Nigeria', '9,10,11,12', 'FAO GIEWS Country Brief Nigeria, 14 April 2020 (harvest from September) and 11 January 2012 (completed November/December)', 'https://reliefweb.int/report/nigeria/giews-country-brief-nigeria-14-april-2020'),
 ('Sorghum', 'sorghum,guinea corn', 'Northern Nigeria', '9,10,11,12', 'FAO GIEWS Country Brief Nigeria, 14 April 2020 (harvest from September) and 11 January 2012 (completed November/December)', 'https://reliefweb.int/report/nigeria/giews-country-brief-nigeria-14-april-2020'),
 ('Rice', 'rice,paddy', 'Nigeria', '10,11,12', 'FAO GIEWS Country Brief Nigeria, 14 April 2020 (rice harvested from October) and 11 January 2012 (cereal harvest completed November/December)', 'https://reliefweb.int/report/nigeria/giews-country-brief-nigeria-14-april-2020');
CREATE TABLE IF NOT EXISTS `export_documents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `seller_id` INT NOT NULL,
  `product_id` INT NOT NULL,
  `destination` VARCHAR(20) NOT NULL,            -- EU, UK, US, CA, UAE, ECOWAS, OTHER
  `doc_type` VARCHAR(20) NOT NULL,               -- phytosanitary, origin, lab, other
  `file` VARCHAR(255) NOT NULL,
  `expires_on` DATE NULL,
  `status` VARCHAR(10) NOT NULL DEFAULT 'pending', -- pending, approved, rejected
  `checked_by` INT NULL,
  `note` VARCHAR(255) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY `idx_export_product` (`product_id`, `destination`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE `rfqs` ADD COLUMN IF NOT EXISTS `currency` CHAR(3) NOT NULL DEFAULT 'NGN';
ALTER TABLE `rfqs` ADD COLUMN IF NOT EXISTS `incoterm` VARCHAR(10) NULL;
ALTER TABLE `rfqs` ADD COLUMN IF NOT EXISTS `export_destination` VARCHAR(20) NULL;
