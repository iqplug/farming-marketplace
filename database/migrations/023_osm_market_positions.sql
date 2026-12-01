-- 023: real market positions from OpenStreetMap (v11). Each row is a Farm World market whose name was matched to a named
-- OpenStreetMap marketplace within 6 km of the town (names compared without words like "Market" or "Main"; matches reviewed by hand).
-- The match confirms the market exists at that place, so it is marked verified. Data © OpenStreetMap contributors, ODbL.
-- Safe to re-run: it only sets the same values again.
UPDATE `world_markets` SET `osm_id` = 14286001157, `lat` = -1.2836465, `lng` = 36.8193807, `verified` = 1 WHERE `slug` = 'nairobi-city-market';  -- OSM: City Market
UPDATE `world_markets` SET `osm_id` = 125300906, `lat` = -1.2876109, `lng` = 36.8323602, `verified` = 1 WHERE `slug` = 'nairobi-wakulima-market';  -- OSM: Wakulima Market
UPDATE `world_markets` SET `osm_id` = 5032060364, `lat` = 9.0296278, `lng` = 38.7396038, `verified` = 1 WHERE `slug` = 'addis-ababa-merkato';  -- OSM: Mercato
UPDATE `world_markets` SET `osm_id` = 5077881757, `lat` = 5.3486330, `lng` = -4.0237038, `verified` = 1 WHERE `slug` = 'abidjan-marche-dadjame';  -- OSM: Marché d'Adjamé Dabananni
UPDATE `world_markets` SET `osm_id` = 42211079, `lat` = -26.2297169, `lng` = 28.0794751, `verified` = 1 WHERE `slug` = 'johannesburg-joburg-fresh-produce-market';  -- OSM: Joburg Market
UPDATE `world_markets` SET `osm_id` = 11752969616, `lat` = 11.8363143, `lng` = 13.1538565, `verified` = 1 WHERE `slug` = 'maiduguri-monday-market';  -- OSM: monday market
UPDATE `world_markets` SET `osm_id` = 759470271, `lat` = 6.3347661, `lng` = 5.6197490, `verified` = 1 WHERE `slug` = 'benin-city-oba-market';  -- OSM: Oba Market
UPDATE `world_markets` SET `osm_id` = 8753676025, `lat` = 6.4354497, `lng` = 7.4815672, `verified` = 1 WHERE `slug` = 'enugu-ogbete-main-market';  -- OSM: Ogbete main Market
UPDATE `world_markets` SET `osm_id` = 594160275, `lat` = 12.9712284, `lng` = 7.6016692, `verified` = 1 WHERE `slug` = 'katsina-katsina-central-market';  -- OSM: Central Market, Katsina
UPDATE `world_markets` SET `osm_id` = 13047974859, `lat` = 8.4993041, `lng` = 4.5616065, `verified` = 1 WHERE `slug` = 'ilorin-ipata-market';  -- OSM: Ipata Market., Amilegbe Road, Ilorin, Nigeria
UPDATE `world_markets` SET `osm_id` = 13047974785, `lat` = 8.4959867, `lng` = 4.5459987, `verified` = 1 WHERE `slug` = 'ilorin-oja-oba-ilorin';  -- OSM: Oja Oba, Ilorin, Nigeria
UPDATE `world_markets` SET `osm_id` = 10168829108, `lat` = 9.6174065, `lng` = 6.5308373, `verified` = 1 WHERE `slug` = 'minna-kure-ultra-modern-market';  -- OSM: Kure Market
UPDATE `world_markets` SET `osm_id` = 3822301364, `lat` = 7.7807451, `lng` = 4.5577879, `verified` = 1 WHERE `slug` = 'osogbo-igbonna-market';  -- OSM: Igboona Market
UPDATE `world_markets` SET `osm_id` = 2827142, `lat` = 9.9191027, `lng` = 8.8900724, `verified` = 1 WHERE `slug` = 'jos-terminus-market';  -- OSM: Terminus
UPDATE `world_markets` SET `osm_id` = 14312272401, `lat` = 9.9588008, `lng` = 8.8672122, `verified` = 1 WHERE `slug` = 'jos-farin-gada-market';  -- OSM: Farin Gada Market
