<?php

namespace IqpBox\Services;

/** v13 A6: low-stock alerts, a market price hint from checked records only, and a seller's last 14 days. */
final class SellerToolsService
{
    public static function setLowStock(int $sellerId, int $productId, ?int $level): void
    {
        if ($level !== null && ($level < 1 || $level > 1000000)) throw new \DomainException('Enter a level of 1 or more, or leave it empty to switch alerts off.');
        if (\DB::run('UPDATE products SET low_stock_level=?, low_stock_alerted_at=NULL WHERE id=? AND seller_id=?', [$level, $productId, $sellerId]) !== 1
            && !\DB::fetch('SELECT id FROM products WHERE id=? AND seller_id=?', [$productId, $sellerId])) throw new \DomainException('Product not found.');
    }

    /** Cron: tells each seller once when stock falls to their level; resets after restocking. Returns alerts sent. */
    public static function runLowStock(): int
    {
        \DB::run('UPDATE products SET low_stock_alerted_at=NULL WHERE low_stock_alerted_at IS NOT NULL AND (low_stock_level IS NULL OR stock > low_stock_level)');
        $n = 0;
        foreach (\DB::fetchAll("SELECT id, seller_id, name, stock, unit FROM products WHERE low_stock_level IS NOT NULL AND stock <= low_stock_level AND low_stock_alerted_at IS NULL AND status='active' LIMIT 500") as $p) {
            if (\DB::run('UPDATE products SET low_stock_alerted_at=NOW() WHERE id=? AND low_stock_alerted_at IS NULL', [(int)$p['id']]) !== 1) continue;
            if (function_exists('createNotification')) createNotification((int)$p['seller_id'], 'stock', 'Stock is low', $p['name'] . ' has ' . (int)$p['stock'] . ' ' . $p['unit'] . ' left. Update your stock so buyers can keep ordering.', '/dashboard#products');
            $n++;
        }
        return $n;
    }

    /** Latest checked (never estimated) market price for this product, or null. */
    public static function priceHint(int $productId): ?array
    {
        foreach (PriceRecordService::latest(false, $productId) as $r) {
            if (($r['confidence'] ?? '') === 'estimate') continue;
            return ['price' => (float)$r['market_price'], 'unit' => $r['unit'], 'date' => $r['source_date'], 'source' => (string)$r['source_title'], 'url' => $r['source_url'], 'region' => $r['region']];
        }
        return null;
    }

    public static function stats14(int $sellerId): array
    {
        $s = \DB::fetch("SELECT COUNT(DISTINCT o.id) n, COALESCE(SUM(oi.subtotal),0) t FROM orders o JOIN order_items oi ON oi.order_id=o.id AND oi.seller_id=?
                         WHERE o.payment_status='paid' AND o.created_at >= NOW() - INTERVAL 14 DAY", [$sellerId]);
        $views = dbTableExists('world_events') ? (int)\DB::fetch("SELECT COUNT(*) n FROM world_events e JOIN products p ON p.id=e.target_id AND p.seller_id=?
                         WHERE e.event IN ('product_view','add_to_cart') AND e.created_at >= NOW() - INTERVAL 14 DAY", [$sellerId])['n'] : 0;
        return ['paid_orders' => (int)$s['n'], 'naira' => (float)$s['t'], 'views' => $views];
    }
}
