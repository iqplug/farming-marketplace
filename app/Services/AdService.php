<?php

namespace IqpBox\Services;

/**
 * Paid advertising in Farm World.
 *  - Billboards (4 per market; the two inner slots are "prime"): book → 30-minute hold → pay → admin review → live for the
 *    booked number of days, counted from approval. A rejected or cancelled-before-live paid ad is refunded to the wallet.
 *  - Featured stall (gold marker + top of the market list) and Sponsored search result (always labelled "Sponsored"):
 *    book → hold → pay → live immediately (no creative to review).
 * Prices come from ad_rates (admin-editable; seeded with clearly flagged placeholder prices) plus VAT from app_settings.
 */
final class AdService
{
    public const HOLD_MINUTES = 30;
    public const MAX_DAYS = 14;
    public const PRIME_SLOTS = [1, 2];

    public static function rates(): array
    {
        return \DB::fetchAll('SELECT id,placement,tier,label,price_per_day,active,is_placeholder FROM ad_rates ORDER BY placement,tier');
    }
    public static function vatPercent(): float
    {
        try { $r = \DB::fetch('SELECT setting_value FROM app_settings WHERE setting_key="ads_vat_percent"'); return max(0.0, min(50.0, (float)($r['setting_value'] ?? 0))); } catch (\Throwable $e) { return 0.0; }
    }
    public static function boardTier(int $slot): string { return in_array($slot, self::PRIME_SLOTS, true) ? 'prime' : 'standard'; }

    /** @return array{placement:string,tier:string,days:int,per_day:float,subtotal:float,vat_percent:float,vat:float,total:float,placeholder:bool,available:bool} */
    public static function quote(string $placement, string $tier, int $days): array
    {
        $days = max(1, min(self::MAX_DAYS, $days));
        $r = \DB::fetch('SELECT price_per_day,active,is_placeholder FROM ad_rates WHERE placement=? AND tier=?', [$placement, $tier]);
        $per = $r && (int)$r['active'] ? (float)$r['price_per_day'] : 0.0; $sub = round($per * $days, 2); $vp = self::vatPercent(); $vat = round($sub * $vp / 100, 2);
        return ['placement' => $placement, 'tier' => $tier, 'days' => $days, 'per_day' => $per, 'subtotal' => $sub, 'vat_percent' => $vp, 'vat' => $vat, 'total' => round($sub + $vat, 2),
            'placeholder' => (bool)($r['is_placeholder'] ?? 1), 'available' => (bool)($r && (int)$r['active'])];
    }

    /** What is owed for a held booking (used by PaymentGatewayService before sending the buyer to pay). */
    public static function payable(string $purpose, int $id, int $uid): array
    {
        if ($purpose === 'ad_board') {
            $b = \DB::fetch('SELECT b.*,m.name AS market FROM world_billboards b JOIN world_markets m ON m.id=b.market_id WHERE b.id=? AND b.seller_id=?', [$id, $uid]);
            if (!$b) throw new \InvalidArgumentException('Billboard booking not found. Book again.');
            if ($b['pay_status'] !== 'unpaid' || $b['status'] !== 'pending_payment') throw new \InvalidArgumentException('This billboard needs no payment.');
            // extend the hold while the seller is actively paying
            \DB::run('UPDATE world_billboards SET hold_until = NOW() + INTERVAL ' . self::HOLD_MINUTES . ' MINUTE WHERE id=?', [$id]);
            return ['amount' => (float)$b['price_total'], 'label' => 'Billboard ' . ((int)$b['slot'] + 1) . ' at ' . $b['market'] . ', ' . (int)$b['days'] . ' day' . ((int)$b['days'] === 1 ? '' : 's')];
        }
        $p = \DB::fetch('SELECT * FROM world_promos WHERE id=? AND seller_id=?', [$id, $uid]);
        if (!$p) throw new \InvalidArgumentException('Promotion not found. Book again.');
        if ($p['pay_status'] !== 'unpaid' || $p['status'] !== 'pending_payment') throw new \InvalidArgumentException('This promotion needs no payment.');
        \DB::run('UPDATE world_promos SET hold_until = NOW() + INTERVAL ' . self::HOLD_MINUTES . ' MINUTE WHERE id=?', [$id]);
        return ['amount' => (float)$p['price_total'], 'label' => ($p['kind'] === 'featured' ? 'Featured stall' : 'Sponsored search') . ', ' . (int)$p['days'] . ' day' . ((int)$p['days'] === 1 ? '' : 's')];
    }

    /** Called once per confirmed payment. */
    public static function paid(string $purpose, int $id, int $uid, float $amount, string $ref): string
    {
        if ($purpose === 'ad_board') {
            $n = \DB::run("UPDATE world_billboards SET pay_status='paid', paid_ref=?, status='review', hold_until=NULL WHERE id=? AND seller_id=? AND status='pending_payment'", [$ref, $id, $uid]);
            if ($n !== 1) { WalletService::credit($uid, $amount, 'refund', $ref, 'Billboard hold had expired; payment credited to wallet'); return 'Your billboard hold had expired, so the payment (₦' . number_format($amount, 2) . ') was added to your wallet. Book again and pay from the wallet.'; }
            if (function_exists('notifyAdmin')) notifyAdmin('Paid billboard waiting for review', "Billboard booking #{$id} was paid ({$ref}). Review it in Admin → Farm World.");
            return 'Payment received. Your billboard goes live as soon as an admin approves it (usually within a day). If it is not approved, you get a full refund to your wallet.';
        }
        $p = \DB::fetch('SELECT * FROM world_promos WHERE id=? AND seller_id=?', [$id, $uid]);
        $n = $p ? \DB::run("UPDATE world_promos SET pay_status='paid', paid_ref=?, status='live', hold_until=NULL, starts_at=NOW(), ends_at=NOW() + INTERVAL ? DAY WHERE id=? AND status='pending_payment'", [$ref, (int)$p['days'], $id]) : 0;
        if ($n !== 1) { WalletService::credit($uid, $amount, 'refund', $ref, 'Promotion hold had expired; payment credited to wallet'); return 'Your booking hold had expired, so the payment was added to your wallet.'; }
        return ($p['kind'] === 'featured' ? 'Your stall is now featured' : 'Your product is now sponsored in search') . ' for ' . (int)$p['days'] . ' day' . ((int)$p['days'] === 1 ? '' : 's') . '.';
    }

    /* ───────────── admin review ───────────── */
    public static function reviewQueue(): array
    {
        return \DB::fetchAll("SELECT b.*,m.name AS market,u.name AS seller,u.email FROM world_billboards b JOIN world_markets m ON m.id=b.market_id JOIN users u ON u.id=b.seller_id WHERE b.status='review' ORDER BY b.id");
    }
    public static function approveBoard(int $id): void
    {
        $b = \DB::fetch("SELECT * FROM world_billboards WHERE id=? AND status='review'", [$id]);
        if (!$b) throw new \InvalidArgumentException('Nothing to approve.');
        \DB::run("UPDATE world_billboards SET status='live', ends_at = NOW() + INTERVAL ? DAY WHERE id=?", [(int)$b['days'], $id]);
        if (function_exists('createNotification')) createNotification((int)$b['seller_id'], 'ads', 'Billboard approved', 'Your billboard "' . $b['headline'] . '" is live for ' . (int)$b['days'] . ' days.', '/world/');
    }
    /** Reject (or remove) a billboard; refunds a paid booking that has not gone live, pro-rata never (admin removes live ads only for policy breaches). */
    public static function rejectBoard(int $id, string $reason = ''): string
    {
        $b = \DB::fetch('SELECT * FROM world_billboards WHERE id=?', [$id]);
        if (!$b) throw new \InvalidArgumentException('Billboard not found.');
        $msg = 'Removed.';
        if ($b['pay_status'] === 'paid' && in_array($b['status'], ['review', 'pending_payment'], true) && (float)$b['price_total'] > 0) {
            WalletService::credit((int)$b['seller_id'], (float)$b['price_total'], 'refund', (string)($b['paid_ref'] ?: 'ADB-' . $id), 'Billboard not approved' . ($reason ? ': ' . $reason : ''));
            $msg = 'Rejected and refunded ₦' . number_format((float)$b['price_total'], 2) . ' to the seller\'s wallet.';
        }
        if (!empty($b['image_path'])) @unlink(dirname(__DIR__, 2) . '/' . $b['image_path']);
        \DB::run('DELETE FROM world_billboards WHERE id=?', [$id]);
        if (function_exists('createNotification')) createNotification((int)$b['seller_id'], 'ads', 'Billboard not approved', 'Your billboard "' . $b['headline'] . '" was not approved' . ($reason ? ' (' . $reason . ')' : '') . '. ' . ($b['pay_status'] === 'paid' ? 'The full amount was refunded to your wallet.' : ''), '/world/');
        return $msg;
    }

    public static function releaseExpiredHolds(): int
    {
        $a = \DB::run("DELETE FROM world_billboards WHERE status='pending_payment' AND pay_status='unpaid' AND hold_until < NOW()");
        $b = \DB::run("UPDATE world_promos SET status='expired' WHERE status='pending_payment' AND pay_status='unpaid' AND hold_until < NOW()");
        \DB::run("UPDATE world_promos SET status='ended' WHERE status='live' AND ends_at <= NOW()");
        return $a + $b;
    }

    /* ───────────── featured stall + sponsored search ───────────── */
    public static function bookPromo(array $user, string $kind, int $stallId, ?int $productId, int $days): array
    {
        if (!in_array($kind, ['featured', 'sponsored'], true)) throw new \InvalidArgumentException('Unknown promotion.');
        $uid = (int)$user['id'];
        $s = \DB::fetch('SELECT s.id,m.city_id FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE s.id=? AND s.seller_id=?', [$stallId, $uid]);
        if (!$s) throw new \InvalidArgumentException('Pick one of your stalls.');
        if ($kind === 'sponsored' && (!$productId || !\DB::fetch("SELECT 1 x FROM products WHERE id=? AND seller_id=? AND status='active'", [$productId, $uid]))) throw new \InvalidArgumentException('Pick one of your active products to sponsor.');
        self::releaseExpiredHolds();
        if (\DB::fetch("SELECT 1 x FROM world_promos WHERE stall_id=? AND kind=? AND status IN ('pending_payment','live')", [$stallId, $kind])) throw new \InvalidArgumentException('This stall already has an active ' . ($kind === 'featured' ? 'featured slot' : 'sponsored product') . '.');
        $q = self::quote($kind, 'standard', $days);
        if (!$q['available']) throw new \InvalidArgumentException('This promotion is not on sale right now.');
        $free = $q['total'] <= 0;
        $id = (int)\DB::insert('INSERT INTO world_promos (kind,seller_id,stall_id,product_id,city_id,days,price_total,status,pay_status,hold_until,starts_at,ends_at) VALUES (?,?,?,?,?,?,?,?,?,' . ($free ? 'NULL,NOW(),NOW() + INTERVAL ? DAY' : 'NOW() + INTERVAL ' . self::HOLD_MINUTES . ' MINUTE,NULL,NULL') . ')',
            array_merge([$kind, $uid, $stallId, $kind === 'sponsored' ? $productId : null, (int)$s['city_id'], $q['days'], $q['total'], $free ? 'live' : 'pending_payment', $free ? 'free' : 'unpaid'], $free ? [$q['days']] : []));
        return ['id' => $id, 'quote' => $q, 'needs_payment' => !$free];
    }
    public static function cancelPromo(array $user, int $id): void
    {
        $n = \DB::run("UPDATE world_promos SET status='cancelled' WHERE id=? AND seller_id=? AND status='pending_payment'", [$id, (int)$user['id']]);
        if ($n !== 1) throw new \InvalidArgumentException('Only unpaid bookings can be cancelled. Paid promotions run until they end.');
    }
    /** @return array{featured:array<int,int>,sponsored:array<int,int>} stall ids and product ids live in a city */
    public static function liveForCity(int $cityId): array
    {
        $rows = \DB::fetchAll("SELECT id,kind,stall_id,product_id FROM world_promos WHERE city_id=? AND status='live' AND ends_at > NOW()", [$cityId]);
        $f = []; $s = [];
        foreach ($rows as $r) { if ($r['kind'] === 'featured') $f[(int)$r['stall_id']] = (int)$r['id']; elseif ($r['product_id']) $s[(int)$r['product_id']] = (int)$r['id']; }
        return ['featured' => $f, 'sponsored' => $s];
    }
    public static function countPromo(string $col, array $ids): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids))); if (!$ids) return;
        $col = $col === 'clicks' ? 'clicks' : 'impressions';
        \DB::run("UPDATE world_promos SET $col=$col+1 WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
    }

    /* ───────────── attribution ───────────── */
    public static function recordClick(string $adKind, int $adId, ?int $userId): void
    {
        $seller = $adKind === 'board' ? \DB::fetch('SELECT seller_id FROM world_billboards WHERE id=?', [$adId]) : \DB::fetch('SELECT seller_id FROM world_promos WHERE id=?', [$adId]);
        if ($seller) \DB::run('INSERT INTO ad_clicks (ad_kind,ad_id,seller_id,user_id) VALUES (?,?,?,?)', [$adKind, $adId, (int)$seller['seller_id'], $userId]);
    }
    /** Paid orders of this seller's products, placed by a signed-in buyer within 7 days after clicking this ad. */
    public static function ordersAfterClick(string $adKind, int $adId): int
    {
        $r = \DB::fetch("SELECT COUNT(DISTINCT o.id) n FROM ad_clicks c
            JOIN orders o ON o.buyer_id=c.user_id AND o.payment_status='paid' AND o.created_at >= c.created_at AND o.created_at <= c.created_at + INTERVAL 7 DAY
            JOIN order_items oi ON oi.order_id=o.id AND oi.seller_id=c.seller_id
            WHERE c.ad_kind=? AND c.ad_id=? AND c.user_id IS NOT NULL", [$adKind, $adId]);
        return (int)($r['n'] ?? 0);
    }
}
