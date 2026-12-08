<?php

namespace IqpBox\Services;

/**
 * v13 A3: saved baskets for restaurants and shops. Save a basket from a past order or by hand, put it back in the cart
 * in one tap (price rises above 10% and missing stock are shown), and repeat weekly or every 2 weeks: when due, cron
 * fills the cart and tells the buyer to check and pay. Nothing is ever ordered or charged without the buyer's checkout.
 */
final class BasketService
{
    public const SCHEDULES = ['none' => 0, 'weekly' => 7, 'biweekly' => 14];

    public static function fromOrder(int $buyerId, string $ref, string $name): int
    {
        $o = \DB::fetch('SELECT id FROM orders WHERE order_ref=? AND buyer_id=?', [$ref, $buyerId]);
        if (!$o) throw new \DomainException('Order not found.');
        $items = \DB::fetchAll('SELECT product_id, qty, price FROM order_items WHERE order_id=?', [(int)$o['id']]);
        return self::save($buyerId, $name, array_map(fn($r) => ['product_id' => (int)$r['product_id'], 'qty' => (int)$r['qty'], 'price' => (float)$r['price']], $items));
    }

    public static function save(int $buyerId, string $name, array $items): int
    {
        $name = trim($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) throw new \DomainException('Name the basket (2 to 60 letters).');
        if (!$items || count($items) > 50) throw new \DomainException('A basket holds 1 to 50 products.');
        if ((int)\DB::fetch('SELECT COUNT(*) n FROM saved_baskets WHERE buyer_id=?', [$buyerId])['n'] >= 20) throw new \DomainException('You have 20 baskets. Delete one first.');
        $id = (int)\DB::insert('INSERT INTO saved_baskets (buyer_id, name) VALUES (?,?)', [$buyerId, $name]);
        foreach ($items as $it) {
            $p = \DB::fetch('SELECT id, price FROM products WHERE id=?', [(int)$it['product_id']]);
            if (!$p || (int)$it['qty'] < 1) continue;
            \DB::run('INSERT INTO saved_basket_items (basket_id, product_id, qty, price_when_saved) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE qty=qty+VALUES(qty)',
                [$id, (int)$p['id'], min(100000, (int)$it['qty']), (float)($it['price'] ?? $p['price'])]);
        }
        return $id;
    }

    public static function mine(int $buyerId): array
    {
        $bs = \DB::fetchAll('SELECT * FROM saved_baskets WHERE buyer_id=? ORDER BY id DESC', [$buyerId]);
        foreach ($bs as &$b) {
            $b['items'] = \DB::fetchAll('SELECT i.product_id, i.qty, i.price_when_saved, p.name, p.unit, p.price, p.stock, p.status FROM saved_basket_items i JOIN products p ON p.id=i.product_id WHERE i.basket_id=?', [(int)$b['id']]);
        }
        return $bs;
    }

    private static function own(int $buyerId, int $id): array
    {
        $b = \DB::fetch('SELECT * FROM saved_baskets WHERE id=? AND buyer_id=?', [$id, $buyerId]);
        if (!$b) throw new \DomainException('Basket not found.');
        return $b;
    }

    /** Puts the basket in the cart. Returns what was added, skipped and which prices rose more than 10%. */
    public static function toCart(int $buyerId, int $id): array
    {
        self::own($buyerId, $id);
        $r = ['added' => [], 'skipped' => [], 'price_changes' => []];
        foreach (\DB::fetchAll('SELECT i.*, p.name, p.price, p.stock, p.status, p.seller_id FROM saved_basket_items i JOIN products p ON p.id=i.product_id WHERE i.basket_id=?', [$id]) as $it) {
            if ($it['status'] !== 'active' || (int)$it['stock'] < (int)$it['qty'] || (int)$it['seller_id'] === $buyerId) { $r['skipped'][] = $it['name']; continue; }
            \DB::run('INSERT INTO cart (user_id, product_id, qty) VALUES (?,?,?) ON DUPLICATE KEY UPDATE qty=VALUES(qty)', [$buyerId, (int)$it['product_id'], (int)$it['qty']]);
            $r['added'][] = $it['name'];
            $old = (float)$it['price_when_saved'];
            if ($old > 0 && ((float)$it['price'] - $old) / $old > 0.10) $r['price_changes'][] = ['name' => $it['name'], 'was' => $old, 'now' => (float)$it['price']];
        }
        return $r;
    }

    public static function setSchedule(int $buyerId, int $id, string $schedule): void
    {
        self::own($buyerId, $id);
        if (!isset(self::SCHEDULES[$schedule])) throw new \DomainException('Choose none, weekly or every 2 weeks.');
        $d = self::SCHEDULES[$schedule];
        \DB::run('UPDATE saved_baskets SET schedule=?, next_run_at=' . ($d ? "NOW() + INTERVAL $d DAY" : 'NULL') . ' WHERE id=?', [$schedule, $id]);
    }

    public static function delete(int $buyerId, int $id): void
    {
        self::own($buyerId, $id);
        \DB::run('DELETE FROM saved_basket_items WHERE basket_id=?', [$id]); \DB::run('DELETE FROM saved_baskets WHERE id=?', [$id]);
    }

    /** Cron: due baskets go into the cart with a notice; the next date moves on. Returns how many ran. */
    public static function runDue(): int
    {
        $n = 0;
        foreach (\DB::fetchAll("SELECT * FROM saved_baskets WHERE schedule<>'none' AND next_run_at <= NOW() LIMIT 200") as $b) {
            $d = self::SCHEDULES[$b['schedule']] ?? 0; if (!$d) continue;
            if (\DB::run("UPDATE saved_baskets SET next_run_at = NOW() + INTERVAL $d DAY WHERE id=? AND next_run_at=?", [(int)$b['id'], $b['next_run_at']]) !== 1) continue;
            $r = self::toCart((int)$b['buyer_id'], (int)$b['id']); $n++;
            $msg = $r['added'] ? count($r['added']) . ' product(s) from "' . $b['name'] . '" are in your cart. Check the prices and pay to order.' : 'Nothing from "' . $b['name'] . '" is in stock right now.';
            if ($r['skipped']) $msg .= ' Not available: ' . implode(', ', array_slice($r['skipped'], 0, 5)) . '.';
            if ($r['price_changes']) $msg .= ' Price went up more than 10%: ' . implode(', ', array_map(fn($c) => $c['name'], $r['price_changes'])) . '.';
            if (function_exists('createNotification')) createNotification((int)$b['buyer_id'], 'order', 'Your repeat basket is ready', $msg, '/cart');
        }
        return $n;
    }

    /** Paid spend per month and category for the last $months months. */
    public static function spend(int $buyerId, int $months = 6): array
    {
        $months = max(1, min(24, $months));
        return \DB::fetchAll("SELECT DATE_FORMAT(o.created_at, '%Y-%m') AS month, COALESCE(c.name, 'Other') AS category, SUM(oi.subtotal) AS total, COUNT(DISTINCT o.id) AS orders
            FROM orders o JOIN order_items oi ON oi.order_id=o.id LEFT JOIN products p ON p.id=oi.product_id LEFT JOIN categories c ON c.id=p.category_id
            WHERE o.buyer_id=? AND o.payment_status='paid' AND o.created_at >= NOW() - INTERVAL $months MONTH
            GROUP BY month, category ORDER BY month DESC, total DESC", [$buyerId]);
    }
}
