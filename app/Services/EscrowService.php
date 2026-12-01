<?php

namespace IqpBox\Services;

use IqpBox\Support\StateMachine;

/**
 * Escrow: one wallet per seller per order, with a 40% dispatch and a 60% delivery milestone.
 * Wallets are created once and never reset; milestones release once.
 */
final class EscrowService
{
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
        if (dbTableExists('order_events')) {
            \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                [(int)$w['order_id'], $actorId ?: null, 'escrow_milestone_released', $w['status'], $status, json_encode(['milestone_id' => $milestoneId, 'amount' => $m['amount'], 'seller_id' => $w['seller_id']])]);
        }
    }
}
