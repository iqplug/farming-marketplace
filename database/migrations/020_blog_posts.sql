-- 020: blog posts live in the database (stage 2). Staff write them in Admin → Blog.
-- The two starting posts only describe how this marketplace actually works.
CREATE TABLE IF NOT EXISTS `blog_posts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(160) NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `excerpt` VARCHAR(400) NOT NULL DEFAULT '',
  `body` MEDIUMTEXT NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Guides',
  `status` VARCHAR(16) NOT NULL DEFAULT 'draft',
  `author_id` INT UNSIGNED NULL,
  `published_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_blog_slug` (`slug`),
  KEY `idx_blog_pub` (`status`, `published_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starter posts go in only when the table is empty, so posts staff delete or rename never come back on a re-run.
INSERT INTO `blog_posts` (`slug`, `title`, `excerpt`, `body`, `category`, `status`, `published_at`)
SELECT * FROM (
SELECT 'how-escrow-works-on-iqp-farms',
 'How escrow works when you buy on IQP Farms',
 'Your money waits in escrow until you confirm the goods arrived. Here is each step, with the time limits.',
 'When you pay for an order, the money does not go to the seller straight away. It is held in escrow.\n\nIf you order from more than one seller, each seller''s share is held separately, so one late delivery does not hold up the others.\n\nAn order that is not paid within 24 hours is cancelled and the stock goes back on sale.\n\nWhen the seller marks your order as dispatched, check the goods when they arrive. Press "Confirm delivery" and the seller is paid. If something is wrong, press "Report a problem" instead. The money stays in escrow while IQP staff look at the case with you and the seller.\n\nIf you do nothing for 7 days after dispatch and have not reported a problem, the money is released to the seller automatically.\n\nIQP Farms does not take a fee from the escrow at the moment.',
 'Guides', 'published', '2026-12-01 09:00:00' UNION ALL
SELECT 'where-our-market-prices-come-from',
 'Where the market prices on IQP Farms come from',
 'IQP staff record prices on market visits. Each price shows when it was taken and where.',
 'The price board on the home page shows prices that IQP staff record when they visit markets.\n\nEvery price shows the date it was recorded and its source. Prices more than 7 days old are shown in grey so you can tell at a glance that they may have moved.\n\nIf no one has recorded a price yet, the board says so instead of showing a guess.\n\nPrices on the board are a guide. The price you pay is the one on the product page or in the quote a seller sends you.',
 'Guides', 'published', '2026-12-01 09:00:00'
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM `blog_posts`);
