-- ============================================================
-- IQPBox v5.8 — Messaging + media samples
-- SAFE & REVERSIBLE. Run once in phpMyAdmin.
-- ============================================================

-- Conversation threads (buyer ↔ seller, optionally tied to order/rfq)
CREATE TABLE IF NOT EXISTS msg_threads (
    id INT AUTO_INCREMENT PRIMARY KEY,
    buyer_id INT NOT NULL,
    seller_id INT NOT NULL,
    order_id INT NULL,
    rfq_id INT NULL,
    subject VARCHAR(191) NULL,
    last_msg_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_pair (buyer_id, seller_id, order_id, rfq_id),
    INDEX(buyer_id), INDEX(seller_id), INDEX(last_msg_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Messages within a thread (text + optional media)
CREATE TABLE IF NOT EXISTS msg_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    thread_id INT NOT NULL,
    sender_id INT NOT NULL,
    body TEXT NULL,
    media_path VARCHAR(255) NULL,
    media_type VARCHAR(16) NULL,           -- 'image' | 'video'
    read_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX(thread_id, created_at), INDEX(sender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- RFQ quote sample media (seller shows product sample photo/video)
ALTER TABLE rfq_quotes
    ADD COLUMN IF NOT EXISTS sample_path VARCHAR(255) NULL AFTER message,
    ADD COLUMN IF NOT EXISTS sample_type VARCHAR(16) NULL AFTER sample_path;

-- ROLLBACK:
--   DROP TABLE IF EXISTS msg_messages;
--   DROP TABLE IF EXISTS msg_threads;
--   ALTER TABLE rfq_quotes DROP COLUMN sample_type, DROP COLUMN sample_path;
