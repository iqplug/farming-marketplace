<?php

namespace IqpBox\Services;

use IqpBox\Support\StateMachine;

/**
 * Escrow: one wallet per seller per order, with a 40% dispatch and a 60% delivery milestone.
 * Wallets are created once and never reset; milestones release once.
 */
final class EscrowService
{
    /** v15.4: IQP's commission on sales, in percent of what is released to the seller (app_settings commission_percent, default 1). */
    public static function commissionPercent(): float
    {
        $r = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='commission_percent'");
        $v = $r ? (float)$r['v'] : 1.0;
        return max(0.0, min(20.0, $v));
    }

    /** Records IQP's commission when money is released to a seller (a COMMISSION ledger entry, subtracted from their balance). */
    private static function commission(array $w, float $released, string $note): void
    {
        $c = round($released * self::commissionPercent() / 100, 2);
        if ($c > 0 && function_exists('ledgerEntry')) ledgerEntry('COMMISSION', (int)$w['order_id'], (int)$w['buyer_id'], (int)$w['seller_id'], $c, $note);
    }

    /** Releases one milestone and moves its amount to the seller's released balance. Throws if not allowed. */
    public static function releaseMilestone(int $milestoneId, int $actorId): void
    {
        $m = \DB::fetch('SELECT * FROM escrow_milestones WHERE id=? FOR UPDATE', [$milestoneId]);
        if (!$m) {
            throw new \DomainException('Escrow milestone not found.');
        }
        StateMachine::assert('milestone', (string)$m['status'], 'released');
        $w = \DB::fetch('SELECT * FROM escrow_wallets WHERE id=? FOR UPDATE', [(int)$m['escrow_wallet_id']]);
        if (!$w || in_array($w['status'], ['released', 'refunded', 'disputed'], true)) {
            throw new \DomainException('This escrow is ' . ($w['status'] ?? 'missing') . ', so nothing can be released.');
        }
        $released = round((float)$w['amount_released'] + (float)$m['amount'], 2);
        $held = max(0.0, round((float)$w['amount_total'] - $released, 2));
        $status = $held > 0 ? 'partial_release' : 'released';
        \DB::run('UPDATE escrow_milestones SET status="released", approved_by=?, approved_at=NOW() WHERE id=? AND status<>"released"', [$actorId ?: null, $milestoneId]);
        \DB::run('UPDATE escrow_wallets SET amount_released=?, amount_held=?, status=?, updated_at=NOW() WHERE id=?', [$released, $held, $status, (int)$w['id']]);
        // The seller's balance is the sum of RELEASE ledger entries: one per released milestone.
        if (function_exists('ledgerEntry')) {
            ledgerEntry('RELEASE', (int)$w['order_id'], (int)$w['buyer_id'], (int)$w['seller_id'], (float)$m['amount'], 'Escrow milestone #' . $milestoneId . ' released');
            self::commission($w, (float)$m['amount'], 'Commission on escrow milestone #' . $milestoneId);
        }
        if (dbTableExists('order_events')) {
            \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                [(int)$w['order_id'], $actorId ?: null, 'escrow_milestone_released', $w['status'], $status, json_encode(['milestone_id' => $milestoneId, 'amount' => $m['amount'], 'seller_id' => $w['seller_id']])]);
        }
    }

    /**
     * Each seller's share of an order: their items plus a share of shipping in proportion to their items.
     * Worked in kobo; the rounding remainder goes to the lowest seller id, so the shares add up to the order total.
     * @return list<array{seller_id:int,subtotal:string,shipping:string,amount:string}>
     */
    public static function split(int $orderId): array
    {
        $o = \DB::fetch('SELECT id,total,shipping_cost FROM orders WHERE id=?', [$orderId]);
        if (!$o) {
            throw new \DomainException('Order not found.');
        }
        $rows = \DB::fetchAll('SELECT seller_id, SUM(subtotal) sub FROM order_items WHERE order_id=? AND seller_id IS NOT NULL GROUP BY seller_id ORDER BY seller_id', [$orderId]);
        if (!$rows) {
            return [];
        }
        $k = fn($v) => (int)round(((float)$v) * 100);
        $subs = array_map(fn($r) => $k($r['sub']), $rows);
        $subTotal = array_sum($subs);
        $totalK = $k($o['total']);
        // whatever the order charges on top of items (fees), except IQP Rider fees, which belong to the rider (v15.0)
        $shipK = $totalK - $subTotal - RiderService::orderFeesKobo($orderId);
        $shares = [];
        foreach ($subs as $i => $sk) {
            $shares[$i] = $subTotal > 0 ? (int)floor($shipK * $sk / $subTotal + 0.5) : 0;
        }
        $shares[0] += $shipK - array_sum($shares);  // remainder to the lowest seller id
        $out = [];
        foreach ($rows as $i => $r) {
            $out[] = [
                'seller_id' => (int)$r['seller_id'],
                'subtotal' => number_format($subs[$i] / 100, 2, '.', ''),
                'shipping' => number_format($shares[$i] / 100, 2, '.', ''),
                'amount' => number_format(($subs[$i] + $shares[$i]) / 100, 2, '.', ''),
            ];
        }
        return $out;
    }

    /**
     * Creates the missing escrow wallets (one per seller) with 40% / 60% milestones. Never touches an existing wallet.
     * Call inside the payment transaction. Returns how many wallets were created now.
     */
    public static function openForOrder(int $orderId, int $actorId = 0): int
    {
        $o = \DB::fetch('SELECT id,buyer_id FROM orders WHERE id=?', [$orderId]);
        if (!$o) {
            throw new \DomainException('Order not found.');
        }
        $made = 0;
        foreach (self::split($orderId) as $p) {
            \DB::run('INSERT IGNORE INTO order_sellers (order_id,seller_id,subtotal,shipping) VALUES (?,?,?,?)', [$orderId, $p['seller_id'], $p['subtotal'], $p['shipping']]);
            $n = \DB::run('INSERT IGNORE INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status) VALUES (?,?,?,?,0,?,"holding")',
                [$orderId, $o['buyer_id'], $p['seller_id'], $p['amount'], $p['amount']]);
            if ($n < 1) {
                continue;
            }
            $made++;
            $wid = (int)\DB::fetch('SELECT id FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$orderId, $p['seller_id']])['id'];
            $first = round((float)$p['amount'] * 0.40, 2);
            $second = round((float)$p['amount'] - $first, 2);
            \DB::run('INSERT INTO escrow_milestones (escrow_wallet_id,title,amount,status) VALUES (?, "Dispatch Confirmed", ?, "pending"), (?, "Delivery Confirmed", ?, "pending")', [$wid, $first, $wid, $second]);
            if (dbTableExists('order_events')) {
                \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                    [$orderId, $actorId ?: null, 'escrow_wallet_initialized', null, 'holding', json_encode(['seller_id' => $p['seller_id'], 'amount' => $p['amount']])]);
            }
        }
        return $made;
    }

    /** Sellers on an order (for IQPScore and notifications). @return int[] */
    public static function sellerIds(int $orderId): array
    {
        return array_map('intval', array_column(\DB::fetchAll('SELECT DISTINCT seller_id FROM order_items WHERE order_id=? AND seller_id IS NOT NULL', [$orderId]), 'seller_id'));
    }

    /**
     * Superadmin records a payment the gateway did not confirm (e.g. a bank transfer seen on the statement).
     * Needs a reason of at least 10 characters and the bank or gateway reference. Opens escrow like a normal payment.
     */
    public static function markPaidManually(int $orderId, array $actor, string $reason, string $reference): void
    {
        if (!\IqpBox\Security\Permission::canFor($actor, 'payment.mark_paid')) {
            throw new \DomainException('Only the CEO account can mark an order paid by hand.');
        }
        $reason = trim($reason); $reference = trim($reference);
        if (mb_strlen($reason) < 10) {
            throw new \InvalidArgumentException('Give a reason of at least 10 characters (for example, where you saw the money).');
        }
        if ($reference === '') {
            throw new \InvalidArgumentException('Enter the bank or gateway reference.');
        }
        $pdo = \DB::conn();
        $own = !$pdo->inTransaction();
        if ($own) { $pdo->beginTransaction(); }
        try {
            $o = \DB::fetch('SELECT id,payment_status,status,expired_at FROM orders WHERE id=? FOR UPDATE', [$orderId]);
            if (!$o) { throw new \DomainException('Order not found.'); }
            StateMachine::assert('payment', (string)$o['payment_status'], 'paid');
            if ($o['status'] === 'cancelled' || !empty($o['expired_at'])) {
                throw new \DomainException('This order was cancelled or expired. Create a new order instead.');
            }
            \DB::run('UPDATE orders SET payment_status="paid", paid_manually_by=?, paid_manually_reason=?, paid_manually_ref=? WHERE id=?', [(int)$actor['id'], mb_substr($reason, 0, 255), mb_substr($reference, 0, 120), $orderId]);
            if (dbTableExists('order_events')) {
                \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                    [$orderId, (int)$actor['id'], 'payment_marked_paid_manually', $o['payment_status'], 'paid', json_encode(['reason' => $reason, 'reference' => $reference])]);
            }
            self::openForOrder($orderId, (int)$actor['id']);
            audit('payment.mark_paid_manually', 'order', $orderId, ['payment_status' => $o['payment_status']], ['payment_status' => 'paid', 'reason' => $reason, 'reference' => $reference]);
            if ($own) { $pdo->commit(); }
        } catch (\Throwable $e) {
            if ($own && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    /**
     * Buyer confirms delivery: marks the order delivered and releases every pending milestone of each seller's
     * escrow (disputed, refunded or already released escrows are left alone). Writes one RELEASE ledger entry per
     * seller for exactly what was released now. Safe to call twice: the second call releases nothing.
     * Returns the naira amount released by this call.
     */
    public static function confirmDelivery(int $orderId, int $buyerId): float
    {
        $pdo = \DB::conn();
        $own = !$pdo->inTransaction();
        if ($own) { $pdo->beginTransaction(); }
        try {
            $o = \DB::fetch('SELECT id,order_ref,buyer_id,status,payment_status FROM orders WHERE id=? FOR UPDATE', [$orderId]);
            if (!$o || (int)$o['buyer_id'] !== $buyerId) { throw new \DomainException('Order not found.'); }
            if ($o['payment_status'] !== 'paid') { throw new \DomainException('Delivery confirmation unlocks after payment.'); }
            if (!in_array($o['status'], ['shipped', 'delivered'], true)) { throw new \DomainException('Confirm after the order has shipped.'); }
            if ($o['status'] === 'shipped') {
                \DB::run("UPDATE orders SET status='delivered' WHERE id=?", [$orderId]);
                if (dbTableExists('order_events')) {
                    \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status) VALUES (?,?,?,?,?)', [$orderId, $buyerId, 'order_status_changed', 'shipped', 'delivered']);
                }
            }
            $total = 0.0;
            foreach (\DB::fetchAll('SELECT * FROM escrow_wallets WHERE order_id=? FOR UPDATE', [$orderId]) as $w) {
                if (!in_array($w['status'], ['holding', 'partial_release'], true)) { continue; }
                $now = 0.0;
                foreach (\DB::fetchAll("SELECT id, amount FROM escrow_milestones WHERE escrow_wallet_id=? AND status IN ('pending','approved') ORDER BY id", [(int)$w['id']]) as $m) {
                    self::releaseMilestone((int)$m['id'], $buyerId);
                    $now += (float)$m['amount'];
                }
                if ($now > 0) {
                    if (function_exists('createNotification')) {
                        createNotification((int)$w['seller_id'], 'escrow', 'Escrow released', 'Buyer confirmed delivery of ' . $o['order_ref'] . '. ₦' . number_format($now, 2) . ' released to your balance.', '/?tab=dashboard');
                    }
                    $total += $now;
                }
            }
            if ($own) { $pdo->commit(); }
            return round($total, 2);
        } catch (\Throwable $e) {
            if ($own && $pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    /** Admin releases a whole escrow: releases each remaining milestone, so the seller's balance gets the ledger entries. */
    public static function releaseWallet(int $walletId, int $actorId): void
    {
        $w = \DB::fetch('SELECT * FROM escrow_wallets WHERE id=? FOR UPDATE', [$walletId]);
        if (!$w) { throw new \DomainException('Escrow wallet not found.'); }
        StateMachine::assert('escrow', (string)$w['status'], 'released');
        if ($w['status'] === 'disputed') {
            // releasing a disputed escrow is a deliberate decision: reopen it for release first
            \DB::run("UPDATE escrow_wallets SET status=IF(amount_released>0,'partial_release','holding') WHERE id=?", [$walletId]);
        }
        $ms = \DB::fetchAll("SELECT id FROM escrow_milestones WHERE escrow_wallet_id=? AND status IN ('pending','approved') ORDER BY id", [$walletId]);
        foreach ($ms as $m) { self::releaseMilestone((int)$m['id'], $actorId); }
        $w2 = \DB::fetch('SELECT * FROM escrow_wallets WHERE id=?', [$walletId]);
        if ((float)$w2['amount_held'] > 0) {   // an old escrow with no milestones: release what is held in one entry
            $held = (float)$w2['amount_held'];
            \DB::run("UPDATE escrow_wallets SET amount_released=amount_total, amount_held=0, status='released', updated_at=NOW() WHERE id=?", [$walletId]);
            if (function_exists('ledgerEntry')) { ledgerEntry('RELEASE', (int)$w2['order_id'], (int)$w2['buyer_id'], (int)$w2['seller_id'], $held, 'Escrow #' . $walletId . ' released by admin'); self::commission($w2, $held, 'Commission on escrow #' . $walletId); }
        }
    }

    /** Closes one escrow as refunded: what is still held goes back to the buyer (REFUND ledger entry); released money stays released. */
    public static function refundWallet(int $walletId, int $actorId): void
    {
        $w = \DB::fetch('SELECT * FROM escrow_wallets WHERE id=? FOR UPDATE', [$walletId]);
        if (!$w) { throw new \DomainException('Escrow wallet not found.'); }
        if ($w['status'] === 'refunded') { return; }
        StateMachine::assert('escrow', (string)$w['status'], 'refunded');
        $held = (float)$w['amount_held'];
        \DB::run("UPDATE escrow_wallets SET status='refunded', amount_held=0, updated_at=NOW() WHERE id=?", [$walletId]);
        \DB::run("UPDATE escrow_milestones SET status='rejected' WHERE escrow_wallet_id=? AND status IN ('pending','approved')", [$walletId]);
        if ($held > 0 && function_exists('ledgerEntry')) {
            ledgerEntry('REFUND', (int)$w['order_id'], (int)$w['buyer_id'], (int)$w['seller_id'], $held, 'Escrow #' . $walletId . ' refunded');
        }
    }

    public static function refundOrder(int $orderId, int $actorId): void
    {
        foreach (\DB::fetchAll("SELECT id FROM escrow_wallets WHERE order_id=? AND status IN ('holding','partial_release','disputed')", [$orderId]) as $w) {
            self::refundWallet((int)$w['id'], $actorId);
        }
    }
}
