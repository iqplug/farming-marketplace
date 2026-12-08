-- 023: real market positions from OpenStreetMap (v11). Each row is a Farm World market whose name was matched to a named
-- OpenStreetMap marketplace within 6 km of the town (names compared without words like "Market" or "Main"; matches reviewed by hand).
-- The match confirms the market exists at that place, so it is marked verified. Placeholder names ("<Town> Main Market") that
-- matched the town's real market take the OpenStreetMap name. Data © OpenStreetMap contributors, ODbL. Safe to re-run.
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
UPDATE `world_markets` SET `osm_id` = 3577283350, `lat` = 6.6958325, `lng` = -1.6210457, `verified` = 1 WHERE `slug` = 'kumasi-kejetia-market';  -- OSM: Kejetia Market
UPDATE `world_markets` SET `osm_id` = 161834654, `lat` = 0.3098299, `lng` = 32.5739369, `verified` = 1 WHERE `slug` = 'kampala-owino-st-balikuddembe-market';  -- OSM: Owino Market
UPDATE `world_markets` SET `osm_id` = 333303175, `lat` = 0.3112762, `lng` = 32.5798541, `verified` = 1 WHERE `slug` = 'kampala-nakasero-market';  -- OSM: Nakaseero Market
UPDATE `world_markets` SET `osm_id` = 454516520, `lat` = 4.0467959, `lng` = 9.7148621, `verified` = 1 WHERE `slug` = 'douala-marche-mboppi';  -- OSM: Marché Mboppi
UPDATE `world_markets` SET `osm_id` = 214613002, `lat` = -17.8572455, `lng` = 31.0395628, `verified` = 1 WHERE `slug` = 'harare-mbare-musika';  -- OSM: Mbare Market
UPDATE `world_markets` SET `osm_id` = 242924493, `lat` = -25.9706850, `lng` = 32.5689504, `verified` = 1 WHERE `slug` = 'maputo-mercado-central-de-maputo';  -- OSM: Mercado Central
UPDATE `world_markets` SET `osm_id` = 95130058, `lat` = 36.7974064, `lng` = 10.1773198, `verified` = 1 WHERE `slug` = 'tunis-marche-central-de-tunis';  -- OSM: السوق المركزي - Marché de Tunis
UPDATE `world_markets` SET `osm_id` = 667045713, `lat` = 5.1152569, `lng` = 7.3341760, `verified` = 1 WHERE `slug` = 'aba-ariaria-international-market';  -- OSM: Ariaria International Market
UPDATE `world_markets` SET `osm_id` = 4843854722, `lat` = 14.9225860, `lng` = -23.5096357, `verified` = 1 WHERE `slug` = 'praia-sucupira-market';  -- OSM: Mercado de Sucupira
UPDATE `world_markets` SET `osm_id` = 1381294435, `lat` = -4.2895718, `lng` = 15.2492343, `verified` = 1 WHERE `slug` = 'brazzaville-marche-total';  -- OSM: Marché Total Bacongo
UPDATE `world_markets` SET `osm_id` = 5399579030, `lat` = -26.3267781, `lng` = 31.1435764, `verified` = 1, `name` = 'Mbabane Market' WHERE `slug` = 'mbabane-mbabane-main-market';  -- OSM: Mbabane Market
UPDATE `world_markets` SET `osm_id` = 7533735478, `lat` = -26.4992606, `lng` = 31.3760664, `verified` = 1, `name` = 'Manzini Market' WHERE `slug` = 'manzini-manzini-main-market';  -- OSM: Manzini Market
UPDATE `world_markets` SET `osm_id` = 14082088074, `lat` = 0.4012508, `lng` = 9.4519147, `verified` = 1 WHERE `slug` = 'libreville-mont-bouet-market';  -- OSM: Marché Mont-Bouët
UPDATE `world_markets` SET `osm_id` = 255666858, `lat` = 13.4541143, `lng` = -16.5717857, `verified` = 1 WHERE `slug` = 'banjul-albert-market';  -- OSM: Albert Market
UPDATE `world_markets` SET `osm_id` = 244777018, `lat` = 13.2727239, `lng` = -16.6482751, `verified` = 1, `name` = 'Brikama Market' WHERE `slug` = 'brikama-brikama-main-market';  -- OSM: Brikama Market
UPDATE `world_markets` SET `osm_id` = 2084166768, `lat` = 11.8575068, `lng` = -15.5934186, `verified` = 1 WHERE `slug` = 'bissau-bandim-market';  -- OSM: Mercado de Bandim
UPDATE `world_markets` SET `osm_id` = 365872973, `lat` = -29.3148012, `lng` = 27.4960777, `verified` = 1, `name` = 'Maseru Market' WHERE `slug` = 'maseru-maseru-main-market';  -- OSM: Maseru Market
UPDATE `world_markets` SET `osm_id` = 30408320, `lat` = -18.9082429, `lng` = 47.5269626, `verified` = 1 WHERE `slug` = 'antananarivo-analakely-market';  -- OSM: Analakely
UPDATE `world_markets` SET `osm_id` = 447446170, `lat` = -13.9932881, `lng` = 33.7776499, `verified` = 1, `name` = 'Lilongwe Central Market' WHERE `slug` = 'lilongwe-lilongwe-main-market';  -- OSM: Lilongwe Central Market
UPDATE `world_markets` SET `osm_id` = 201954582, `lat` = 12.6440798, `lng` = -7.9966903, `verified` = 1 WHERE `slug` = 'bamako-grand-marche';  -- OSM: Grand Marché
UPDATE `world_markets` SET `osm_id` = 446625670, `lat` = -4.6214504, `lng` = 55.4514521, `verified` = 1 WHERE `slug` = 'victoria-sir-selwyn-selwyn-clarke-market';  -- OSM: Sir Selwyn Selwyn Clarke Market
UPDATE `world_markets` SET `osm_id` = 225408162, `lat` = 4.0968355, `lng` = 30.6800615, `verified` = 1, `name` = 'Yei Central Market' WHERE `slug` = 'yei-yei-main-market';  -- OSM: Yei Central Market
