<?php
// v13 A1: proof of handover. The buyer holds a 6-digit code; the seller enters it at delivery with a photo and GPS.
// A correct code marks delivery and shortens the escrow release window; a photo alone never does.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\HandoverService as HO;
use IqpBox\Services\TradeService;
return [
    'the code is 6 digits, stable per order, and only the buyer sees it' => function () {
        [$i, $oid, $ref] = v13_paid_order();
        $a = HO::buyerView($ref, (int)$i['buyer']); $b = HO::buyerView($ref, (int)$i['buyer']);
        t_assert(preg_match('/^\d{6}$/', $a['code']) === 1, 'six digits'); t_equal($a['code'], $b['code'], 'stable');
        v13_throws(fn() => HO::buyerView($ref, (int)$i['sellerA']), 'not found');
    },
    'the seller must have dispatched, and only their own order' => function () {
        [$i, $oid, $ref] = v13_paid_order(); $code = HO::buyerView($ref, (int)$i['buyer'])['code'];
        v13_throws(fn() => HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], $code, null, null, null, null), 'dispatched');
        TradeService::dispatch($ref, (int)$i['sellerA'], 'WB-1', null);
        v13_throws(fn() => HO::confirm($ref, (int)$i['sellerB'], (int)$i['sellerB'], $code, null, null, null, null), 'not found');
    },
    'wrong codes are counted and lock after 5 in an hour' => function () {
        [$i, $oid, $ref] = v13_paid_order(); TradeService::dispatch($ref, (int)$i['sellerA'], 'WB-2', null);
        $good = HO::buyerView($ref, (int)$i['buyer'])['code']; $bad = $good === '000000' ? '111111' : '000000';
        for ($k = 0; $k < 5; $k++) v13_throws(fn() => HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], $bad, null, null, null, null), 'Wrong code');
        v13_throws(fn() => HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], $good, null, null, null, null), 'Too many');
    },
    'a correct code marks delivery and brings the release forward; replay is refused' => function () {
        [$i, $oid, $ref] = v13_paid_order(); TradeService::dispatch($ref, (int)$i['sellerA'], 'WB-3', null);
        $code = HO::buyerView($ref, (int)$i['buyer'])['code'];
        HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], $code, 'uploads/dispatch/x.jpg', 6.5244, 3.3792, 12);
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'delivered', 'delivered');
        $h = (float)\DB::fetch("SELECT TIMESTAMPDIFF(HOUR, NOW(), MIN(m.auto_release_at)) h FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=?", [$oid])['h'];
        t_assert($h <= 48 && $h >= 46, 'release within 48 hours: ' . $h);
        t_equal(\DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND m.status='released'", [$oid])['n'], 0, 'nothing released yet');
        v13_throws(fn() => HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], $code, null, null, null, null), 'already');
        $v = HO::forOrder($oid); t_equal([$v[0]['method'], (float)$v[0]['lat']], ['code', 6.5244], 'recorded');
    },
    'a photo alone records the handover but changes nothing in escrow' => function () {
        [$i, $oid, $ref] = v13_paid_order(); TradeService::dispatch($ref, (int)$i['sellerA'], 'WB-4', null);
        $before = \DB::fetch("SELECT MIN(m.auto_release_at) t FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=?", [$oid])['t'];
        v13_throws(fn() => HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], '', null, null, null, null), 'photo');
        HO::confirm($ref, (int)$i['sellerA'], (int)$i['sellerA'], '', 'uploads/dispatch/y.jpg', null, null, null);
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'shipped', 'still shipped');
        t_equal(\DB::fetch("SELECT MIN(m.auto_release_at) t FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=?", [$oid])['t'], $before, 'window unchanged');
    },
];
