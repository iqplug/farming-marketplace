-- v14: finish half-done features, Farm World open world, AI agent, Africa export.
-- Every statement is safe to run again (install_db.php runs all migrations each time).

-- Phase 1: orders made by older code started as "processing" before anyone paid. Unpaid orders are "pending".
ALTER TABLE `orders` ALTER COLUMN `status` SET DEFAULT 'pending';
UPDATE `orders` SET `status` = 'pending' WHERE `status` = 'processing' AND `payment_status` <> 'paid';

-- Phase 1: 7-day forecasts (Open-Meteo), cached 3 hours per city, for the Farm weather page and the AI agent.
CREATE TABLE IF NOT EXISTS `weather_forecast` (
  `city_id` INT NOT NULL PRIMARY KEY,
  `data` MEDIUMTEXT NOT NULL,
  `fetched_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Phase 4: export rules per destination, editable in Admin → Export rules. Seeded once (INSERT IGNORE keeps staff edits).
CREATE TABLE IF NOT EXISTS `export_rules` (
  `code` VARCHAR(20) NOT NULL PRIMARY KEY,
  `flag` VARCHAR(16) NOT NULL DEFAULT '',
  `name` VARCHAR(80) NOT NULL,
  `region` VARCHAR(10) NOT NULL DEFAULT 'africa',
  `sort` INT NOT NULL DEFAULT 100,
  `documents` TEXT NOT NULL,                    -- one per line
  `note` TEXT NULL,
  `sources` TEXT NULL,                          -- JSON [[title, url], ...]
  `checked_at` DATE NULL,                       -- when IQP staff last checked the sources (NULL = not yet; seeds start unchecked)
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO `export_rules` (`code`,`flag`,`name`,`region`,`sort`,`documents`,`note`,`sources`,`checked_at`) VALUES
('ecowas', '🌍', 'ECOWAS (12 member countries)', 'africa', 10, 'Phytosanitary certificate from NAQS
ECOWAS certificate of origin (ETLS) if the buyer''s customs asks for one
Commercial invoice and packing list
NEPC exporter registration', 'Members: Benin, Cabo Verde, Côte d''Ivoire, The Gambia, Ghana, Guinea, Guinea-Bissau, Liberia, Nigeria, Senegal, Sierra Leone and Togo. Agricultural and livestock products from ECOWAS countries trade duty-free under the ECOWAS Trade Liberalisation Scheme (ETLS). The ECOWAS origin protocol says a certificate of origin is not required for agricultural and livestock products, and ECOWAS launched an electronic certificate of origin in November 2024.', '[["ECOWAS ETLS FAQ", "https://etls.ecowas.int/faqs/"], ["ECOWAS e-Certificate of Origin", "https://www.ecowas.int/?p=108403"]]', NULL),
('aes', '🌍', 'Mali, Burkina Faso and Niger (AES)', 'africa', 20, 'Phytosanitary certificate from NAQS
Certificate of origin
Commercial invoice and packing list', 'The three countries left ECOWAS on 29 January 2025 and formed the Alliance of Sahel States (AES). ECOWAS said it would keep treating goods from them under the ETLS, and in 2025 the AES put a 0.5% levy on goods coming in from ECOWAS countries. Ask your buyer which charges apply at the border.', '[["ECOWAS: withdrawal effective", "https://www.ecowas.int/?p=110341"], ["ECOWAS press statement on ETLS treatment", "https://ecowas.int/press-statement-2/"], ["AES 0.5% import levy (AllAfrica, Apr 2025)", "https://allafrica.com/stories/202504020030.html"]]', NULL),
('afcfta', '🌍', 'AfCFTA (rest of Africa)', 'africa', 30, 'AfCFTA certificate of origin from the Nigeria Customs Service
Supplier/producer''s declaration and origin declaration form
Permits from NEPC, NAQS, NAFDAC or SON as the product needs
Customs bill of entry, bill of lading, commercial invoice, packing list
Certificate of analysis', 'To pay the lower AfCFTA tariff, goods must originate in an AfCFTA country and travel with an AfCFTA certificate of origin. Rules of origin differ by product, so check yours. Nigeria cut the processing time for AfCFTA certificates of origin to 24 hours in September 2026. Look up the tariff for your product and destination in the AfCFTA e-Tariff Book.', '[["AfCFTA rules of origin manual", "https://au-afcfta.org/wp-content/uploads/2024/02/RoO-Manual-English.pdf"], ["AfCFTA e-Tariff Book", "https://etariff.au-afcfta.org"], ["Nigeria''s 24-hour AfCFTA certificate (Sep 2026)", "https://allafrica.com/stories/202609110080.html"]]', NULL),
('ghana', '🇬🇭', 'Ghana', 'africa', 40, 'Buyer registered with Ghana''s PPRSD as an importer, with a PPRSD import permit
Phytosanitary certificate from NAQS
ECOWAS (ETLS) certificate of origin if asked
Commercial invoice and packing list', 'In Ghana, importers of agricultural products must register with the Plant Protection and Regulatory Services Directorate (PPRSD) and get an import permit. Some products also need Ghana FDA approval.', '[["US trade.gov: Ghana import requirements", "https://www.trade.gov/knowledge-product/ghana-import-requirements-and-documentation"]]', NULL),
('southafrica', '🇿🇦', 'South Africa', 'africa', 50, 'South African plant import permit held by the buyer (from NPPOZA, valid one year)
Original phytosanitary certificate from NAQS, sent with the goods
AfCFTA certificate of origin for the AfCFTA tariff
Commercial invoice, packing list, bill of lading', 'Most plant products need a South African import permit. Send a copy of the permit to NAQS before inspection; the original phytosanitary certificate must travel with the consignment, and inspectors check it at the port.', '[["gov.za: plant import permit", "https://www.gov.za/services/export-permits-import/phytosanitary-permit"]]', NULL),
('kenya', '🇰🇪', 'Kenya', 'africa', 60, 'KEPHIS import permit held by the buyer
Original phytosanitary certificate from NAQS
AfCFTA certificate of origin for the AfCFTA tariff
Commercial invoice and packing list', 'Kenya''s Plant Protection Rules say no one may import a plant or plant product without a KEPHIS import permit and the original phytosanitary certificate from the exporting country.', '[["Kenya Plant Protection (Importation) Rules", "https://new.kenyalaw.org/akn/ke/act/ln/2009/108/eng@2022-12-31"]]', NULL),
('egypt', '🇪🇬', 'Egypt', 'africa', 70, 'Import permit from Egypt''s Central Administration of Plant Quarantine (CAPQ), held by the buyer
Phytosanitary certificate from NAQS
Advance Cargo Information (ACI) registration on the CargoX platform, for grains, pulses, nuts, seeds and other plant products
Commercial invoice, packing list and certificate of origin', 'Egypt needs an import permit from the Central Administration of Plant Quarantine for plants and plant products, and the phytosanitary certificate must meet the permit''s conditions. Exporters of grains, pulses, nuts and seeds must register and file Advance Cargo Information through CargoX before shipping.', '[["Australian Government MICoR: Egypt plant export requirements", "https://micor.agriculture.gov.au/plants/egypt_eg/all"], ["MICoR: Egypt, other plant products and ACI", "https://micor.agriculture.gov.au/plants/egypt_eg/other"], ["GTAI: Egypt plant health rules (German)", "https://www.gtai.de/gtai-de/trade/aegypten/zoll1/marktzugangsvoraussetzungen-in-aegypten-546138"]]', NULL),
('morocco', '🇲🇦', 'Morocco', 'africa', 80, 'Phytosanitary certificate from NAQS (needed for plants and plant products)
Import permit requested by the buyer from ONSSA for some planting material
Certificate of origin
Commercial invoice and packing list', 'Morocco''s food safety office ONSSA inspects imported plants and plant products under Order 593-17. A phytosanitary certificate is required for plants and plant products; grains and seeds for consumption need no import permit, but some planting material does.', '[["MICoR: Morocco grains and seeds", "https://micor.agriculture.gov.au/plants/morocco_ma/other"], ["USDA FAS: Morocco order on phytosanitary inspection", "https://www.fas.usda.gov/data/morocco-order-phytosanitary-inspection-imported-products"], ["trade.gov: Morocco import requirements", "https://www.trade.gov/country-commercial-guides/morocco-import-requirements-and-documentation"]]', NULL),
('eu', '🇪🇺', 'European Union', 'world', 100, 'EUDR plot location data for the buyer''s due diligence statement (cocoa, palm oil and other covered goods)
Phytosanitary Certificate (NAQS)
EU Organic Certification (if applicable)
Certificate of Origin
Fumigation Certificate
Packing List + Commercial Invoice', 'The EU Deforestation Regulation (EUDR) needs plot-level location data for covered goods such as cocoa and palm oil. Check the current start date with your buyer.', '[]', NULL),
('usa', '🇺🇸', 'United States', 'world', 110, 'FSMA Prior Notice (FDA)
Phytosanitary Certificate
FDA Food Facility Registration
Certificate of Origin
Bill of Lading
Customs Bond', 'Send FDA prior notice before the shipment arrives: for sea freight, at least 8 hours before arrival.', '[]', NULL),
('gulf', '🌙', 'Gulf states', 'world', 120, 'Halal Certification (processed food)
Certificate of Origin
Phytosanitary Certificate
SASO Certificate (Saudi Arabia)
Health Certificate
Commercial Invoice', 'Gulf states require Halal certification for most processed agricultural products.', '[]', NULL);

-- Phase 3: the IQP AI agent. Conversations (kept 90 days), actions it proposed and what the person decided, daily usage.
CREATE TABLE IF NOT EXISTS `ai_conversations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,                           -- NULL = a visitor who is not signed in
  `visitor` CHAR(16) NULL,                      -- random code in the visitor's browser (no IP stored)
  `messages` MEDIUMTEXT NOT NULL,               -- JSON: the last turns, text only
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_ai_conv_user` (`user_id`), KEY `idx_ai_conv_updated` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `ai_actions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `conversation_id` INT NULL,
  `kind` VARCHAR(32) NOT NULL,                  -- add_to_cart, set_price_alert, post_rfq, draft_listing
  `params` TEXT NOT NULL,                       -- JSON
  `summary` VARCHAR(400) NOT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'proposed',   -- proposed, done, cancelled, failed, expired
  `result` VARCHAR(400) NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `decided_at` DATETIME NULL,
  KEY `idx_ai_act_user` (`user_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS `ai_usage` (
  `day` DATE NOT NULL,
  `who` VARCHAR(40) NOT NULL,                   -- u:<user id> or v:<visitor code>
  `requests` INT NOT NULL DEFAULT 0,
  `input_tokens` INT NOT NULL DEFAULT 0,
  `output_tokens` INT NOT NULL DEFAULT 0,
  `web_searches` INT NOT NULL DEFAULT 0,
  PRIMARY KEY (`day`, `who`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
