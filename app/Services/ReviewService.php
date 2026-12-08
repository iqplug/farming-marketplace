<?php

namespace IqpBox\Services;

/**
 * Verified reviews (v12). Only the buyer of a paid, delivered order can review an item, once per order line.
 * The seller can reply once. Staff can hide a review (with a reason); hidden reviews leave the product page,
 * the product's rating and the seller's IQPScore. products.rating and products.reviews_count follow the visible reviews.
 */
final class ReviewService
{
    public const MAX_COMMENT = 500;

    /** Delivered items the buyer has not reviewed yet, newest first. */
    public static function eligible(int $buyerId): array
    {
        return \DB::fetchAll(
            "SELECT oi.id AS order_item_id, o.order_ref, oi.product_id, oi.product_name, p.slug, p.image_path
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             LEFT JOIN products p ON p.id = oi.product_id
             LEFT JOIN reviews r ON r.order_item_id = oi.id
             WHERE o.buyer_id = ? AND o.status = 'delivered' AND o.payment_status = 'paid' AND r.id IS NULL
             ORDER BY o.created_at DESC, oi.id DESC LIMIT 50",
            [$buyerId]
        );
    }

    /** @return int the new review id */
    public static function create(int $buyerId, int $orderItemId, int $rating, string $comment, ?string $photoPath): int
    {
        $it = \DB::fetch(
            "SELECT oi.id, oi.order_id, oi.product_id, oi.seller_id FROM order_items oi JOIN orders o ON o.id = oi.order_id
             WHERE oi.id = ? AND o.buyer_id = ? AND o.status = 'delivered' AND o.payment_status = 'paid'",
            [$orderItemId, $buyerId]
        );
        if (!$it) throw new \DomainException('You can review an item once the order is delivered.');
        if ($rating < 1 || $rating > 5) throw new \DomainException('Choose 1 to 5 stars.');
        if (\DB::fetch('SELECT id FROM reviews WHERE order_item_id=?', [$orderItemId])) throw new \DomainException('You already reviewed this item.');
        $comment = mb_substr(trim(preg_replace('/\s+/u', ' ', $comment) ?? ''), 0, self::MAX_COMMENT);
        try {
            $id = (int)\DB::insert(
                "INSERT INTO reviews (product_id, user_id, rating, comment, order_id, order_item_id, seller_id, photo_path, status) VALUES (?,?,?,?,?,?,?,?, 'visible')",
                [(int)$it['product_id'], $buyerId, $rating, $comment, (int)$it['order_id'], $orderItemId, (int)$it['seller_id'], $photoPath]
            );
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') throw new \DomainException('You already reviewed this item.');   // two clicks at once
            throw $e;
        }
        self::recount((int)$it['product_id'], (int)$it['seller_id']);
        if (function_exists('createNotification')) {
            createNotification((int)$it['seller_id'], 'review', 'New review', 'A buyer gave ' . $rating . ' star' . ($rating === 1 ? '' : 's') . '. You can reply from your dashboard.');
        }
        return $id;
    }

    public static function reply(int $sellerId, int $reviewId, string $text): void
    {
        $r = \DB::fetch('SELECT id, seller_reply FROM reviews WHERE id=? AND seller_id=?', [$reviewId, $sellerId]);
        if (!$r) throw new \DomainException('Review not found.');
        if ($r['seller_reply'] !== null && $r['seller_reply'] !== '') throw new \DomainException('You already replied to this review.');
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, self::MAX_COMMENT);
        if ($text === '') throw new \DomainException('Write a reply first.');
        \DB::run('UPDATE reviews SET seller_reply=?, replied_at=NOW() WHERE id=? AND seller_reply IS NULL', [$text, $reviewId]);
    }

    /** Staff hide (with a reason) or show a review. */
    public static function setHidden(int $reviewId, bool $hidden, string $reason, int $adminId): void
    {
        $r = \DB::fetch('SELECT id, product_id, seller_id, status FROM reviews WHERE id=?', [$reviewId]);
        if (!$r) throw new \DomainException('Review not found.');
        $reason = mb_substr(trim($reason), 0, 200);
        if ($hidden && $reason === '') throw new \DomainException('Say why the review is hidden.');
        \DB::run('UPDATE reviews SET status=?, hidden_reason=? WHERE id=?', [$hidden ? 'hidden' : 'visible', $hidden ? $reason : null, $reviewId]);
        if (function_exists('audit')) audit($hidden ? 'review.hide' : 'review.show', 'reviews', $reviewId, $r, ['by' => $adminId, 'reason' => $reason]);
        self::recount((int)$r['product_id'], (int)$r['seller_id']);
    }

    /** Visible reviews of a product for the product page: reviewer's first name only. */
    public static function forProduct(int $productId, int $limit = 20): array
    {
        $rows = \DB::fetchAll(
            "SELECT r.id, r.rating, r.comment, r.photo_path, r.seller_reply, r.created_at, u.name AS reviewer, (r.order_item_id IS NOT NULL) AS verified
             FROM reviews r JOIN users u ON u.id = r.user_id
             WHERE r.product_id = ? AND r.status = 'visible' ORDER BY r.created_at DESC, r.id DESC LIMIT " . max(1, min(50, $limit)),
            [$productId]
        );
        foreach ($rows as &$x) {
            $x['reviewer'] = explode(' ', trim((string)$x['reviewer']))[0] ?: 'Buyer';
            $x['verified'] = (bool)$x['verified'];
        }
        return $rows;
    }

    /** Reviews of a seller's products, for their dashboard. */
    public static function forSeller(int $sellerId): array
    {
        $rows = \DB::fetchAll(
            "SELECT r.id, r.rating, r.comment, r.photo_path, r.seller_reply, r.created_at, r.status, p.name AS product_name, u.name AS reviewer
             FROM reviews r JOIN products p ON p.id = r.product_id JOIN users u ON u.id = r.user_id
             WHERE r.seller_id = ? ORDER BY r.created_at DESC, r.id DESC LIMIT 100",
            [$sellerId]
        );
        foreach ($rows as &$x) $x['reviewer'] = explode(' ', trim((string)$x['reviewer']))[0] ?: 'Buyer';
        return $rows;
    }

    /** products.rating / reviews_count from visible reviews, and the seller's IQPScore. */
    private static function recount(int $productId, int $sellerId): void
    {
        $a = \DB::fetch("SELECT AVG(rating) avg_r, COUNT(*) n FROM reviews WHERE product_id=? AND status='visible'", [$productId]);
        \DB::run('UPDATE products SET rating=?, reviews_count=? WHERE id=?', [(int)$a['n'] > 0 ? round((float)$a['avg_r'], 2) : 0, (int)$a['n'], $productId]);
        if ($sellerId > 0) {
            try { IqpScoreService::computeFor($sellerId); } catch (\Throwable $e) { error_log('review recount score: ' . $e->getMessage()); }
        }
    }
}
