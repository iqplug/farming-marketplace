<?php
use IqpBox\Support\StateMachine;
$ok = function (string $e, string $f, string $t) { try { StateMachine::assert($e, $f, $t); return true; } catch (\DomainException $x) { return false; } };
return [
    'order: allowed steps' => function () use ($ok) {
        foreach ([['pending','processing'],['pending','cancelled'],['processing','shipped'],['processing','cancelled'],['processing','refunded'],['shipped','delivered'],['shipped','refunded'],['delivered','refunded']] as [$f,$t]) t_assert($ok('order',$f,$t), "$f->$t");
    },
    'order: blocked steps' => function () use ($ok) {
        foreach ([['delivered','pending'],['cancelled','processing'],['refunded','delivered'],['pending','shipped'],['shipped','processing']] as [$f,$t]) t_assert(!$ok('order',$f,$t), "$f->$t");
    },
    'payment: never back to unpaid' => function () use ($ok) {
        t_assert($ok('payment','unpaid','paid'), 'pay'); t_assert($ok('payment','paid','refunded'), 'refund');
        t_assert(!$ok('payment','paid','unpaid'), 'unpay'); t_assert(!$ok('payment','refunded','paid'), 'repay');
    },
    'payout steps' => function () use ($ok) {
        t_assert($ok('payout','requested','processing'), 'a'); t_assert($ok('payout','processing','paid'), 'b'); t_assert($ok('payout','requested','rejected'), 'c');
        t_assert(!$ok('payout','paid','requested'), 'paid back'); t_assert(!$ok('payout','rejected','paid'), 'rejected to paid');
    },
    'escrow steps' => function () use ($ok) {
        t_assert($ok('escrow','holding','partial_release'), 'a'); t_assert($ok('escrow','disputed','refunded'), 'b');
        t_assert(!$ok('escrow','released','holding'), 'released back'); t_assert(!$ok('escrow','refunded','holding'), 'refunded back');
    },
    'milestone released only once' => function () use ($ok) {
        t_assert($ok('milestone','pending','released'), 'a'); t_assert($ok('milestone','approved','released'), 'b');
        t_assert(!$ok('milestone','released','released'), 'twice'); t_assert(!$ok('milestone','released','pending'), 'back');
    },
    'same status is a no-op for order, refused message names allowed steps' => function () {
        t_assert(StateMachine::isNoop('order', 'shipped', 'shipped'), 'noop');
        try { StateMachine::assert('order', 'delivered', 'pending'); t_assert(false, 'should throw'); }
        catch (\DomainException $e) { t_equal($e->getMessage(), 'Cannot change order from delivered to pending. Allowed: refunded.', 'copy'); }
    },
    'order past pending needs payment' => function () {
        t_assert(!StateMachine::orderStepAllowed('pending', 'processing', 'unpaid'), 'unpaid processing');
        t_assert(StateMachine::orderStepAllowed('pending', 'processing', 'paid'), 'paid processing');
        t_assert(StateMachine::orderStepAllowed('pending', 'cancelled', 'unpaid'), 'cancel unpaid');
        t_assert(!StateMachine::orderStepAllowed('shipped', 'refunded', 'unpaid'), 'refund unpaid');
    },
];
