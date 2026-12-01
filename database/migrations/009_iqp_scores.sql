-- IQPBOX V5 — IQPScore table. Safe to re-run.
CREATE TABLE IF NOT EXISTS `iqp_scores` (
  `user_id` INT PRIMARY KEY,
  `score` INT NOT NULL DEFAULT 300,
  `verified_orders_pts` INT DEFAULT 0,
  `rating_pts` INT DEFAULT 0,
  `response_pts` INT DEFAULT 0,
  `kyc_pts` INT DEFAULT 0,
  `tier` VARCHAR(20) DEFAULT 'New',
  `computed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
