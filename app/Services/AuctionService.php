<?php

namespace IqpBox\Services;

/**
 * Timed auctions (v12 Later phase). A seller puts a lot (qty of one active product) up with a per-unit start price and a
 * minimum step, ending 10 minutes to 7 days ahead. Buyers bid per unit; nothing is charged while bidding. A bid in the
 * last 2 minutes moves the end 2 minutes past that bid. When it ends (cron/reconcile_payments.php), the top bidder gets
 * a normal unpaid order for the lot (stock reserved, 1% fee, paid into escrow like any order). No bids: unsold.
 */
final class AuctionService
{
    public const SNIPE_SECONDS = 120;

    public static function create(int $sellerId, int $productId, int $qty, float $startPrice, float $minStep, string $endsAt): int
    {
        $p = \DB::fetch('SELECT id, stock, price FROM products WHERE id=? AND seller_id=? AND status="active"', [$productId, $sellerId]);
        if (!$p) throw new \DomainException('Pick one of your own active products.');
        if ($qty < 1) throw new \DomainException('Enter how many units the lot has.');
        if ($qty > (int)$p['stock']) throw new \DomainException('You only have ' . (int)$p['stock'] . ' in stock.');
        if ($startPrice <= 0 || $startPrice > 100000000) throw new \DomainException('Enter a start price per unit.');
        if ($minStep < 1 || $minStep > $startPrice) throw new \DomainException('The bid step must be at least ₦1 and not more than the start price.');
        $t = strtotime($endsAt);
        if (!$t || $t < time() + 600 || $t > time() + 7 * 86400) throw new \DomainException('Set the end between 10 minutes and 7 days from now.');
        if (\DB::fetch("SELECT id FROM auctions WHERE product_id=? AND status IN ('open','closing')", [$productId])) throw new \DomainException('This product already has an auction running.');
        $id = (int)\DB::insert('INSERT INTO auctions (seller_id,product_id,qty,start_price,min_step,ends_at) VALUES (?,?,?,?,?,?)',
            [$sellerId, $productId, $qty, round($startPrice, 2), round($minStep, 2), date('Y-m-d H:i:s', $t)]);
        if (function_exists('audit')) audit('auction.create', 'auction', (string)$id, null, ['product' => $productId, 'qty' => $qty, 'start' => $startPrice]);
        return $id;
    }

    public static function bid(int $buyerId, int $id, float $amount): array
    {
        $amount = round($amount, 2);
        $pdo = \DB::conn(); $pdo->beginTransaction();
        try {
            $a = \DB::fetch("SELECT * FROM auctions WHERE id=? AND status='open' AND ends_at > NOW() FOR UPDATE", [$id]);
            if (!$a) throw new \DomainException('This auction has ended.');
            if ((int)$a['seller_id'] === $buyerId) throw new \DomainException('You cannot bid on your own auction.');
            $top = \DB::fetch('SELECT buyer_id, amount FROM auction_bids WHERE auction_id=? ORDER BY amount DESC, id ASC LIMIT 1', [$id]);
            $min = $top ? (float)$top['amount'] + (float)$a['min_step'] : (float)$a['start_price'];
            if ($amount + 1e-9 < $min) throw new \DomainException('Bid at least ₦' . number_format($min, 2) . ' per unit.');
            if ($amount > 100000000) throw new \DomainException('That bid is too high.');
            \DB::insert('INSERT INTO auction_bids (auction_id,buyer_id,amount) VALUES (?,?,?)', [$id, $buyerId, $amount]);
            $extended = false;
            if (strtotime((string)$a['ends_at']) - time() < self::SNIPE_SECONDS) {
                \DB::run('UPDATE auctions SET ends_at = NOW() + INTERVAL ' . self::SNIPE_SECONDS . ' SECOND WHERE id=?', [$id]); $extended = true;
            }
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if ($top && (int)$top['buyer_id'] !== $buyerId) {
            self::tell((int)$top['buyer_id'], 'You were outbid', 'Someone bid ₦' . number_format($amount, 2) . ' per unit. Bid again before it ends.', '/product/' . self::slug((int)$a['product_id']));
        }
        return ['extended' => $extended];
    }

    /** Seller may cancel only before the first bid. */
    public static function cancel(int $sellerId, int $id): void
    {
        $a = \DB::fetch("SELECT id FROM auctions WHERE id=? AND seller_id=? AND status='open'", [$id, $sellerId]);
        if (!$a) throw new \DomainException('Auction not found.');
        if (\DB::fetch('SELECT id FROM auction_bids WHERE auction_id=? LIMIT 1', [$id])) throw new \DomainException('People have placed bids, so it cannot be cancelled.');
        \DB::run("UPDATE auctions SET status='cancelled', closed_at=NOW() WHERE id=? AND status='open'", [$id]);
    }

    /** The running auction on a product, for the product page (null if none). */
    public static function forProduct(int $productId, ?int $viewerId): ?array
    {
        $a = \DB::fetch("SELECT a.*, p.unit FROM auctions a JOIN products p ON p.id=a.product_id WHERE a.product_id=? AND a.status='open' AND a.ends_at > NOW() ORDER BY a.id DESC LIMIT 1", [$productId]);
        return $a ? self::view($a, $viewerId) : null;
    }

    public static function forSeller(int $sellerId): array
    {
        $rows = \DB::fetchAll('SELECT a.*, p.name AS product, p.unit, p.slug, o.order_ref FROM auctions a JOIN products p ON p.id=a.product_id LEFT JOIN orders o ON o.id=a.order_id WHERE a.seller_id=? ORDER BY a.id DESC LIMIT 30', [$sellerId]);
        return array_map(fn($a) => self::view($a, null) + ['product' => $a['product'], 'slug' => $a['slug'], 'order_ref' => $a['order_ref']], $rows);
    }

    /** Live auctions at stalls in a city, for Farm World. */
    public static function forCity(int $cityId): array
    {
        return \DB::fetchAll("SELECT a.id, a.qty, a.ends_at, p.name AS product, p.unit, p.slug, u.name AS seller,
                (SELECT MAX(b.amount) FROM auction_bids b WHERE b.auction_id=a.id) AS top, a.start_price
            FROM auctions a JOIN products p ON p.id=a.product_id JOIN users u ON u.id=a.seller_id AND u.status='active'
            WHERE a.status='open' AND a.ends_at > NOW()
              AND EXISTS (SELECT 1 FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE s.seller_id=a.seller_id AND m.city_id=?)
            ORDER BY a.ends_at LIMIT 5", [$cityId]);
    }

    private static function view(array $a, ?int $viewerId): array
    {
        $id = (int)$a['id'];
        $top = \DB::fetch('SELECT buyer_id, amount FROM auction_bids WHERE auction_id=? ORDER BY amount DESC, id ASC LIMIT 1', [$id]);
        $n = (int)\DB::fetch('SELECT COUNT(*) n FROM auction_bids WHERE auction_id=?', [$id])['n'];
        $topAmt = $top ? (float)$top['amount'] : null;
        return ['id' => $id, 'qty' => (int)$a['qty'], 'unit' => (string)($a['unit'] ?? ''), 'start_price' => (float)$a['start_price'], 'min_step' => (float)$a['min_step'],
            'ends_at' => date('c', strtotime((string)$a['ends_at'])), 'seconds_left' => max(0, strtotime((string)$a['ends_at']) - time()), 'status' => $a['status'],
            'top' => $topAmt, 'bids' => $n, 'min_next' => $topAmt !== null ? $topAmt + (float)$a['min_step'] : (float)$a['start_price'],
            'you_lead' => $viewerId && $top && (int)$top['buyer_id'] === $viewerId, 'win_price' => $a['win_price'] !== null ? (float)$a['win_price'] : null];
    }

    public static function closeDue(): array
    {
        $n = ['sold' => 0, 'unsold' => 0, 'skipped' => 0];
        foreach (\DB::fetchAll("SELECT * FROM auctions WHERE status='open' AND ends_at <= NOW() ORDER BY id LIMIT 50") as $a) {
            $n[self::close($a)]++;
        }
        return $n;
    }

    private static function close(array $a): string
    {
        $id = (int)$a['id'];
        if (\DB::run("UPDATE auctions SET status='closing' WHERE id=? AND status='open' AND ends_at <= NOW()", [$id]) !== 1) return 'skipped';
        $p = \DB::fetch('SELECT id, name, unit, image, seller_id, slug FROM products WHERE id=?', [(int)$a['product_id']]);
        $top = \DB::fetch('SELECT buyer_id, amount FROM auction_bids WHERE auction_id=? ORDER BY amount DESC, id ASC LIMIT 1', [$id]);
        if (!$top) {
            \DB::run("UPDATE auctions SET status='unsold', closed_at=NOW() WHERE id=?", [$id]);
            self::tell((int)$a['seller_id'], 'Auction ended with no bids', 'Nobody bid on ' . $p['name'] . '. You can start another auction.', '/dashboard#auctions');
            return 'unsold';
        }
        try {
            $ref = GroupBuyService::order((int)$top['buyer_id'], $p, (float)$top['amount'], (int)$a['qty'], 'Auction');
        } catch (\DomainException $e) {
            \DB::run("UPDATE auctions SET status='unsold', closed_at=NOW() WHERE id=?", [$id]);
            self::tell((int)$top['buyer_id'], 'Auction: no order', 'You won ' . $p['name'] . ' but ' . $e->getMessage() . ' Nothing was charged.', '/product/' . $p['slug']);
            self::tell((int)$a['seller_id'], 'Auction could not complete', 'The lot of ' . $p['name'] . ' could not be ordered: ' . $e->getMessage(), '/dashboard#auctions');
            return 'unsold';
        }
        \DB::run("UPDATE auctions SET status='sold', winner_id=?, win_price=?, order_id=(SELECT id FROM orders WHERE order_ref=?), closed_at=NOW() WHERE id=?", [(int)$top['buyer_id'], (float)$top['amount'], $ref, $id]);
        self::tell((int)$top['buyer_id'], 'You won the auction: pay for your order', 'Order ' . $ref . ': ' . (int)$a['qty'] . ' ' . $p['unit'] . ' of ' . $p['name'] . ' at ₦' . number_format((float)$top['amount'], 2) . ' each. Pay within 24 hours from the order page; it is held in escrow until delivery.', '/orders/' . $ref);
        self::tell((int)$a['seller_id'], 'Auction sold', $p['name'] . ' sold at ₦' . number_format((float)$top['amount'], 2) . ' per ' . $p['unit'] . '. Dispatch once the buyer pays (order ' . $ref . ').', '/dashboard#orders');
        return 'sold';
    }

    private static function tell(int $uid, string $title, string $msg, string $link): void
    {
        if (function_exists('createNotification')) createNotification($uid, 'auction', $title, $msg, $link);
    }

    private static function slug(int $pid): string { return (string)(\DB::fetch('SELECT slug FROM products WHERE id=?', [$pid])['slug'] ?? ''); }
}
