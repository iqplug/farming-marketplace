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
