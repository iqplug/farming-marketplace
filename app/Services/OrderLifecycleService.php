<?php

namespace IqpBox\Services;

/**
 * Order changes with side effects: cancel and refund (stock comes back), expiry of unpaid orders, marking an order
 * shipped (starts the escrow auto-release clock) and the auto-release itself. Runs from admin and the 10-minute cron.
 */
final class OrderLifecycleService
{
    private static function setting(string $k, string $def): string
    {
        $r = \DB::fetch('SELECT setting_value FROM app_settings WHERE setting_key=?', [$k]);
        return (string)($r['setting_value'] ?? '') !== '' ? (string)$r['setting_value'] : $def;
    }

    private static function inTx(callable $fn)
    {
        $pdo = \DB::conn();
        if ($pdo->inTransaction()) { return $fn(); }
        $pdo->beginTransaction();
        try { $r = $fn(); $pdo->commit(); return $r; } catch (\Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    }

    private static function event(int $orderId, ?int $actorId, string $type, ?string $old, ?string $new, array $payload = []): void
    {
        if (dbTableExists('order_events')) {
            \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                [$orderId, $actorId, $type, $old, $new, $payload ? json_encode($payload) : null]);
        }
    }

    /** Cancel or refund. The caller has checked StateMachine. Stock comes back; held escrow is closed on refund. */
    public static function changeStatus(int $orderId, string $status, ?array $actor, string $reason): void
    {
        self::inTx(function () use ($orderId, $status, $actor, $reason) {
            $o = \DB::fetch('SELECT id,status,payment_status,buyer_id FROM orders WHERE id=? FOR UPDATE', [$orderId]);
            if (!$o) { throw new \DomainException('Order not found.'); }
            // re-check on the locked row: the order may have been paid since the admin page was loaded
            \IqpBox\Support\StateMachine::assert('order', (string)$o['status'], $status);
            if (!\IqpBox\Support\StateMachine::orderStepAllowed((string)$o['status'], $status, (string)$o['payment_status'])) {
                throw new \DomainException($o['payment_status'] === 'paid' ? 'This order is paid. Refund it instead of cancelling.' : 'This order is not paid yet, so it can only be cancelled.');
            }
            \DB::run('UPDATE orders SET status=? WHERE id=?', [$status, $orderId]);
            StockService::returnForOrder($orderId);
            if ($status === 'refunded' && $o['payment_status'] === 'paid') {
                \DB::run('UPDATE orders SET payment_status="refunded" WHERE id=?', [$orderId]);
                EscrowService::refundOrder($orderId, isset($actor['id']) ? (int)$actor['id'] : 0);
                RiderService::refundOrder($orderId);   // v15.0: the rider fee is not in escrow, so it is refunded here
            }
            self::event($orderId, isset($actor['id']) ? (int)$actor['id'] : null, 'order_' . $status, $o['status'], $status, ['reason' => $reason]);
        });
    }

    /** Cancels unpaid orders older than order_expiry_hours (default 24) and returns their stock. Returns how many. */
    public static function expireUnpaid(?int $now = null): int
    {
        $hours = max(1, (int)self::setting('order_expiry_hours', '24'));
        // created_at is set by the database clock, so compare with the database clock (PHP and MySQL time zones may differ).
        // $now (tests) shifts the database clock by the same offset.
        $shift = $now === null ? 0 : $now - time();
        $ids = array_map('intval', array_column(\DB::fetchAll(
            "SELECT id FROM orders WHERE payment_status='unpaid' AND status IN ('pending','processing') AND expired_at IS NULL
             AND created_at < (NOW() + INTERVAL ? SECOND - INTERVAL ? HOUR) LIMIT 500", [$shift, $hours]), 'id'));
        $n = 0;
        foreach ($ids as $id) {
            self::inTx(function () use ($id, &$n) {
                $o = \DB::fetch("SELECT id,status,payment_status FROM orders WHERE id=? FOR UPDATE", [$id]);
                if (!$o || $o['payment_status'] !== 'unpaid') { return; }
                \DB::run("UPDATE orders SET status='cancelled', expired_at=NOW() WHERE id=?", [$id]);
                StockService::returnForOrder($id);
                self::event($id, null, 'order_expired', $o['status'], 'cancelled');
                $n++;
            });
        }
        return $n;
    }

    /** Marks a paid order shipped and starts each held escrow's auto-release clock (escrow_auto_release_days). */
    /**
     * Marks an order shipped and starts the escrow auto-release clock. With $sellerId (Trade Desk dispatch by one seller),
     * only that seller's escrow clock starts, and the order becomes "shipped" only when every seller in it has dispatched.
     */
    public static function markShipped(int $orderId, ?array $actor, ?int $now = null, ?int $sellerId = null): void
    {
        $days = max(1, (int)self::setting('escrow_auto_release_days', '7'));
        $at = date('Y-m-d H:i:s', ($now ?? time()) + $days * 86400);
        $shippedNow = null;                                   // v12: WhatsApp the buyer after the transaction commits
        self::inTx(function () use ($orderId, $actor, $at, $sellerId, &$shippedNow) {
            $o = \DB::fetch('SELECT id,status,payment_status,buyer_id,order_ref FROM orders WHERE id=? FOR UPDATE', [$orderId]);
            if (!$o) { throw new \DomainException('Order not found.'); }
            if ($sellerId !== null) {
                if (!in_array($o['status'], ['processing', 'paid', 'shipped', 'confirmed'], true) && $o['payment_status'] !== 'paid') throw new \DomainException('This order is not paid yet.');
                $started = \DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=? AND m.auto_release_at IS NOT NULL", [$orderId, $sellerId]);
                if ((int)$started['n'] > 0) throw new \DomainException('You already marked this order as dispatched.');
                \DB::run("UPDATE escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id SET m.auto_release_at=?
                          WHERE w.order_id=? AND w.seller_id=? AND m.status IN ('pending','approved') AND w.status IN ('holding','partial_release')", [$at, $orderId, $sellerId]);
                self::event($orderId, isset($actor['id']) ? (int)$actor['id'] : null, 'seller_shipped', $o['status'], $o['status'], ['seller_id' => $sellerId, 'auto_release_at' => $at]);
                $waiting = \DB::fetch("SELECT COUNT(*) n FROM escrow_wallets w WHERE w.order_id=? AND w.status IN ('holding','partial_release')
                                        AND NOT EXISTS (SELECT 1 FROM escrow_milestones m WHERE m.escrow_wallet_id=w.id AND m.auto_release_at IS NOT NULL)", [$orderId]);
                if ((int)$waiting['n'] > 0 || $o['status'] === 'shipped') return;       // other sellers still to dispatch
                if (!\IqpBox\Support\StateMachine::orderStepAllowed((string)$o['status'], 'shipped', (string)$o['payment_status'])) return;
                \DB::run("UPDATE orders SET status='shipped' WHERE id=?", [$orderId]);
                $shippedNow = $o;
                self::event($orderId, isset($actor['id']) ? (int)$actor['id'] : null, 'order_shipped', $o['status'], 'shipped', []);
                return;
            }
            if ($o['status'] !== 'shipped' && !\IqpBox\Support\StateMachine::orderStepAllowed((string)$o['status'], 'shipped', (string)$o['payment_status'])) {
                throw new \DomainException('Cannot change order from ' . $o['status'] . ' to shipped.');
            }
            if ($o['status'] !== 'shipped') {
                \DB::run("UPDATE orders SET status='shipped' WHERE id=?", [$orderId]);
                $shippedNow = $o;
            }
            \DB::run("UPDATE escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id SET m.auto_release_at=?
                      WHERE w.order_id=? AND m.status IN ('pending','approved') AND w.status IN ('holding','partial_release')", [$at, $orderId]);
            self::event($orderId, isset($actor['id']) ? (int)$actor['id'] : null, 'order_shipped', $o['status'], 'shipped', ['auto_release_at' => $at]);
        });
        if ($shippedNow) WhatsAppService::orderUpdate((int)$shippedNow['buyer_id'], (string)$shippedNow['order_ref'], 'On its way. Confirm delivery on iqpbox.com when it arrives so the seller is paid.');
    }

    /** Releases milestones whose auto-release time has passed, unless their escrow is disputed. Returns how many. */
    public static function autoReleaseDue(?int $now = null): int
    {
        $rows = \DB::fetchAll("SELECT m.id FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id
            WHERE m.auto_release_at IS NOT NULL AND m.auto_release_at <= ? AND m.status IN ('pending','approved') AND w.status IN ('holding','partial_release') LIMIT 500",
            [date('Y-m-d H:i:s', $now ?? time())]);
        $n = 0;
        foreach ($rows as $r) {
            try {
                self::inTx(function () use ($r) { EscrowService::releaseMilestone((int)$r['id'], 0); });
                $n++;
            } catch (\DomainException $e) {
                error_log('auto-release skipped milestone ' . $r['id'] . ': ' . $e->getMessage());
            }
        }
        return $n;
    }
}
