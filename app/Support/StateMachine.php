<?php

namespace IqpBox\Support;

/**
 * The only status changes the business allows. Admin pages, APIs, cron and the world all go through this, so a
 * delivered order cannot go back to pending, a paid payout cannot be re-requested and a milestone cannot be
 * released twice.
 */
final class StateMachine
{
    private const MAP = [
        'order' => [
            'pending' => ['processing', 'cancelled'],
            'processing' => ['shipped', 'cancelled', 'refunded'],
            'shipped' => ['delivered', 'refunded'],
            'delivered' => ['refunded'],
            'cancelled' => [],
            'refunded' => [],
        ],
        'payment' => ['unpaid' => ['paid'], 'paid' => ['refunded'], 'refunded' => []],
        'payout' => ['requested' => ['processing', 'rejected'], 'processing' => ['paid', 'rejected'], 'paid' => [], 'rejected' => []],
        'escrow' => [
            'holding' => ['partial_release', 'disputed', 'released', 'refunded'],
            'partial_release' => ['released', 'disputed'],
            'disputed' => ['released', 'refunded'],
            'released' => [],
            'refunded' => [],
        ],
        'milestone' => ['pending' => ['approved', 'released', 'rejected'], 'approved' => ['released', 'rejected'], 'released' => [], 'rejected' => []],
        'dispute' => [
            'open' => ['in_review', 'resolved_buyer', 'resolved_seller', 'rejected'],
            'in_review' => ['resolved_buyer', 'resolved_seller', 'rejected'],
            'resolved_buyer' => [], 'resolved_seller' => [], 'rejected' => [],
        ],
    ];

    public static function allowed(string $entity, string $from): array
    {
        return self::MAP[$entity][$from] ?? [];
    }

    public static function isNoop(string $entity, string $from, string $to): bool
    {
        return $from === $to && isset(self::MAP[$entity][$from]);
    }

    public static function can(string $entity, string $from, string $to): bool
    {
        return in_array($to, self::allowed($entity, $from), true);
    }

    public static function assert(string $entity, string $from, string $to): void
    {
        if (!self::can($entity, $from, $to)) {
            $a = self::allowed($entity, $from);
            throw new \DomainException("Cannot change $entity from $from to $to. Allowed: " . ($a ? implode(', ', $a) : 'none') . '.');
        }
    }

    /** Order steps past pending, and refunds, need a paid order. Cancelling an unpaid order is always fine. */
    public static function orderStepAllowed(string $from, string $to, string $paymentStatus): bool
    {
        if (!self::can('order', $from, $to)) {
            return false;
        }
        if (in_array($to, ['processing', 'shipped', 'delivered', 'refunded'], true)) {
            return $paymentStatus === 'paid';
        }
        if ($to === 'cancelled') {
            return $paymentStatus !== 'paid';   // a paid order is refunded, not cancelled (money would be stuck)
        }
        return true;
    }
}
