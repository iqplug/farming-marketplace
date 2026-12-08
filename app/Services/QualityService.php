<?php

namespace IqpBox\Services;

/**
 * v13 A2: quality grades. Staff write a short A/B/C guide per category (with where it came from). The seller grades each
 * order line at dispatch with at least one photo; staff acting as inspector can override (inspector beats seller).
 * The buyer can dispute a grade once, which opens a normal dispute and holds that seller's escrow.
 * A seller's grade record = counts of the latest grade per graded line; no made-up scores.
 */
final class QualityService
{
    public const GRADES = ['A', 'B', 'C'];

    public static function setGuide(int $adminId, int $categoryId, string $grade, string $description, string $source): void
    {
        $grade = strtoupper(trim($grade)); $description = trim($description);
        if (!in_array($grade, self::GRADES, true)) throw new \DomainException('The grade must be A, B or C.');
        if (mb_strlen($description) < 10 || mb_strlen($description) > 300) throw new \DomainException('Describe the grade in 10 to 300 letters.');
        if (!\DB::fetch('SELECT id FROM categories WHERE id=?', [$categoryId])) throw new \DomainException('Pick a category.');
        \DB::run('INSERT INTO quality_guides (category_id, grade, description, source, approved_by) VALUES (?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE description=VALUES(description), source=VALUES(source), approved_by=VALUES(approved_by)',
            [$categoryId, $grade, $description, mb_substr(trim($source), 0, 255) ?: null, $adminId]);
    }

    public static function guides(?int $categoryId = null): array
    {
        return $categoryId ? \DB::fetchAll('SELECT g.*, c.name AS category FROM quality_guides g JOIN categories c ON c.id=g.category_id WHERE g.category_id=? ORDER BY g.grade', [$categoryId])
                           : \DB::fetchAll('SELECT g.*, c.name AS category FROM quality_guides g JOIN categories c ON c.id=g.category_id ORDER BY c.name, g.grade');
    }

    /** $inspector = staff override. Sellers need a photo and may regrade until the buyer has the goods. */
    public static function grade(int $userId, int $orderItemId, string $grade, array $photos, bool $inspector): void
    {
        $grade = strtoupper(trim($grade));
        if (!in_array($grade, self::GRADES, true)) throw new \DomainException('The grade must be A, B or C.');
        $it = \DB::fetch('SELECT oi.id, oi.seller_id, o.status, o.payment_status FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.id=?', [$orderItemId]);
        if (!$it || (!$inspector && (int)$it['seller_id'] !== $userId) || $it['payment_status'] !== 'paid') throw new \DomainException('Order line not found.');
        $photos = array_values(array_filter(array_slice($photos, 0, 4), fn($p) => is_string($p) && $p !== ''));
        if (!$inspector) {
            if (!$photos) throw new \DomainException('Add at least one photo of the produce.');
            if (in_array($it['status'], ['delivered', 'completed', 'cancelled', 'refunded'], true)) throw new \DomainException('This order can no longer be graded.');
            \DB::run("DELETE FROM order_item_grades WHERE order_item_id=? AND role='seller' AND disputed=0", [$orderItemId]);
        }
        \DB::insert('INSERT INTO order_item_grades (order_item_id, seller_id, grade, photos_json, graded_by, role) VALUES (?,?,?,?,?,?)',
            [$orderItemId, (int)$it['seller_id'], $grade, json_encode($photos), $userId, $inspector ? 'inspector' : 'seller']);
    }

    /** order_item_id => latest grade (inspector first). */
    public static function forOrder(int $orderId): array
    {
        $out = [];
        foreach (\DB::fetchAll("SELECT g.* FROM order_item_grades g JOIN order_items oi ON oi.id=g.order_item_id WHERE oi.order_id=? ORDER BY (g.role='inspector'), g.id", [$orderId]) as $g) {
            $g['photos'] = json_decode((string)$g['photos_json'], true) ?: []; unset($g['photos_json']);
            $out[(int)$g['order_item_id']] = $g;
        }
        return $out;
    }

    public static function dispute(int $buyerId, int $orderItemId, string $reason): int
    {
        $it = \DB::fetch('SELECT oi.id, oi.seller_id, o.order_ref, o.buyer_id FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.id=?', [$orderItemId]);
        if (!$it || (int)$it['buyer_id'] !== $buyerId) throw new \DomainException('Order line not found.');
        if (\DB::fetch('SELECT id FROM order_item_grades WHERE order_item_id=? AND disputed=1', [$orderItemId])) throw new \DomainException('You already disputed this grade.');
        if (!\DB::fetch('SELECT id FROM order_item_grades WHERE order_item_id=?', [$orderItemId])) throw new \DomainException('This line has no grade yet.');
        $id = TradeService::reportProblem((string)$it['order_ref'], $buyerId, 'Wrong grade: ' . trim($reason), (int)$it['seller_id']);
        \DB::run('UPDATE order_item_grades SET disputed=1 WHERE order_item_id=?', [$orderItemId]);
        return $id;
    }

    /** grade => count of graded lines (latest grade per line). */
    public static function sellerRecord(int $sellerId): array
    {
        $rows = \DB::fetchAll("SELECT g.order_item_id, g.grade FROM order_item_grades g WHERE g.seller_id=? ORDER BY (g.role='inspector'), g.id", [$sellerId]);
        $latest = []; foreach ($rows as $r) $latest[(int)$r['order_item_id']] = $r['grade'];
        $out = ['A' => 0, 'B' => 0, 'C' => 0]; foreach ($latest as $g) $out[$g]++;
        return $out;
    }
}
