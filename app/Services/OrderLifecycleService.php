<?php

namespace IqpBox\Services;

/** Order status changes that have side effects (cancel, refund). */
final class OrderLifecycleService
{
    /** Sets a cancelled or refunded status. Caller has already checked StateMachine and runs this in a transaction. */
    public static function changeStatus(int $orderId, string $status, ?array $actor, string $reason): void
    {
        \DB::run('UPDATE orders SET status=? WHERE id=?', [$status, $orderId]);
    }
}
