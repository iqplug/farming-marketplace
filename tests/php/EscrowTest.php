<?php
use IqpBox\Services\EscrowService;
/** Makes a paid order with the given [sellerKey => [[productIndex, qty], ...]] lines and shipping. Returns order id. */
function t_make_order(array $f, array $lines, float $shipping = 0.0, string $pay = 'unpaid', string $status = 'pending'): int {
    $sub = 0.0; $items = [];
    foreach ($lines as $who => $ls) foreach ($ls as [$i, $q]) {
        $pid = $f['products'][$who][$i]; $p = \DB::fetch('SELECT id,name,price,seller_id FROM products WHERE id=?', [$pid]);
        $items[] = [$p, $q]; $sub += (float)$p['price'] * $q;
    }
    $oid = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,?,?,?,?,?)',
        ['T-' . bin2hex(random_bytes(5)), $f['buyer'], $sub, $shipping, $sub + $shipping, $status, $pay]);
    foreach ($items as [$p, $q]) \DB::run('INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,?, "kg",?,?,?)', [$oid, $p['id'], $p['seller_id'], $p['name'], $p['price'], $q, $p['price'] * $q]);
    return $oid;
}
return [
    'releasing a milestone moves its amount once' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]]], 0, 'paid', 'processing');
        $wid = (int)\DB::insert('INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status) VALUES (?,?,?,1300,0,1300,"holding")', [$oid, $f['buyer'], $f['sellerA']]);
        $m1 = (int)\DB::insert('INSERT INTO escrow_milestones (escrow_wallet_id,title,amount,status) VALUES (?, "Dispatch Confirmed", 520, "pending")', [$wid]);
        EscrowService::releaseMilestone($m1, $f['superadmin']);
        $w = \DB::fetch('SELECT * FROM escrow_wallets WHERE id=?', [$wid]);
        t_equal([(float)$w['amount_released'], (float)$w['amount_held'], $w['status']], [520.0, 780.0, 'partial_release'], 'after first');
        try { EscrowService::releaseMilestone($m1, $f['superadmin']); t_assert(false, 'second release should throw'); } catch (\DomainException $e) {}
        $w = \DB::fetch('SELECT amount_released FROM escrow_wallets WHERE id=?', [$wid]);
        t_equal((float)$w['amount_released'], 520.0, 'not doubled');
    },
    'split shares shipping by subtotal and sums to the order total' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]], 'sellerB' => [[0, 1]]], 1000.0);
        $parts = EscrowService::split($oid);
        $by = []; foreach ($parts as $p) $by[$p['seller_id']] = $p;
        t_equal($by[$f['sellerA']]['amount'], '1719.35', 'A');
        t_equal($by[$f['sellerB']]['amount'], '2380.65', 'B');
        t_equal(number_format(array_sum(array_map(fn($p) => (float)$p['amount'], $parts)), 2, '.', ''), '4100.00', 'sum');
    },
    'kobo remainder goes to the lowest seller id' => function () {
        $f = t_db_reset_fixture();
        \DB::run('UPDATE products SET price=1 WHERE id IN (?,?)', [$f['products']['sellerA'][1], $f['products']['sellerB'][1]]);
        $oid = t_make_order($f, ['sellerA' => [[1, 1]], 'sellerB' => [[1, 2]]], 1.0);   // shipping 1.00 split 1:2 -> 0.33 / 0.67
        $parts = EscrowService::split($oid);
        t_equal(number_format(array_sum(array_map(fn($p) => (float)$p['amount'], $parts)), 2, '.', ''), '4.00', 'sum');
        t_db_reset_fixture();
    },
    'openForOrder creates one wallet per seller, once' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]], 'sellerB' => [[0, 1]]], 1000.0, 'paid', 'processing');
        t_equal(EscrowService::openForOrder($oid), 2, 'first');
        t_equal(EscrowService::openForOrder($oid), 0, 'second');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM escrow_wallets WHERE order_id=?', [$oid])['n'], 2, 'wallets');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=?', [$oid])['n'], 4, 'milestones');
        $w = \DB::fetch('SELECT amount_total, amount_held FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $f['sellerA']]);
        t_equal([(float)$w['amount_total'], (float)$w['amount_held']], [1719.35, 1719.35], 'A wallet');
        $ms = \DB::fetchAll('SELECT amount FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=? ORDER BY m.id', [$oid, $f['sellerA']]);
        t_equal(array_map(fn($r) => (float)$r['amount'], $ms), [687.74, 1031.61], '40/60 split sums to wallet');
    },
    'a released escrow is never reset' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]]], 0, 'paid', 'processing');
        EscrowService::openForOrder($oid);
        \DB::run('UPDATE escrow_wallets SET status="released", amount_released=amount_total, amount_held=0 WHERE order_id=?', [$oid]);
        EscrowService::openForOrder($oid);
        t_equal(\DB::fetch('SELECT status FROM escrow_wallets WHERE order_id=?', [$oid])['status'], 'released', 'still released');
    },
    'manual mark-paid: superadmin only, needs reason and reference' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]], 'sellerB' => [[0, 1]]], 1000.0);
        $admin = ['id' => $f['admin'], 'role' => 'admin']; $sup = ['id' => $f['superadmin'], 'role' => 'superadmin'];
        $refused = function ($fn) { try { $fn(); return false; } catch (\Throwable $e) { return true; } };
        t_assert($refused(fn() => EscrowService::markPaidManually($oid, $admin, 'Bank transfer seen on statement', 'GTB-123')), 'admin refused');
        t_assert($refused(fn() => EscrowService::markPaidManually($oid, $sup, 'short', 'GTB-123')), 'short reason refused');
        t_assert($refused(fn() => EscrowService::markPaidManually($oid, $sup, 'Bank transfer seen on statement', '')), 'no reference refused');
        EscrowService::markPaidManually($oid, $sup, 'Bank transfer seen on statement', 'GTB-123');
        $o = \DB::fetch('SELECT payment_status, paid_manually_by, paid_manually_ref FROM orders WHERE id=?', [$oid]);
        t_equal([$o['payment_status'], (int)$o['paid_manually_by'], $o['paid_manually_ref']], ['paid', $f['superadmin'], 'GTB-123'], 'order');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM escrow_wallets WHERE order_id=?', [$oid])['n'], 2, 'two escrows');
        t_assert($refused(fn() => EscrowService::markPaidManually($oid, $sup, 'Bank transfer seen on statement', 'GTB-123')), 'second mark refused');
    },
    'confirming delivery releases each seller their own share, once' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]], 'sellerB' => [[0, 1]]], 1000.0, 'paid', 'shipped');
        EscrowService::openForOrder($oid);
        $r1 = EscrowService::confirmDelivery($oid, $f['buyer']);
        $r2 = EscrowService::confirmDelivery($oid, $f['buyer']);
        $ledger = \DB::fetchAll("SELECT seller_id, SUM(amount_kobo) amount_kobo FROM wallet_ledger WHERE order_id=? AND entry_type='RELEASE' GROUP BY seller_id ORDER BY seller_id", [$oid]);
        t_equal(array_map(fn($r) => [(int)$r['seller_id'], (int)$r['amount_kobo']], $ledger), [[$f['sellerA'], 171935], [$f['sellerB'], 238065]], 'ledger per seller');
        t_equal($r2, 0.0, 'second confirm releases nothing');
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'delivered', 'order delivered');
        t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND m.status<>'released'", [$oid])['n'], 0, 'milestones released');
    },
    'a disputed seller share is not released on delivery' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]], 'sellerB' => [[0, 1]]], 0.0, 'paid', 'shipped');
        EscrowService::openForOrder($oid);
        \DB::run('UPDATE escrow_wallets SET status="disputed" WHERE order_id=? AND seller_id=?', [$oid, $f['sellerB']]);
        EscrowService::confirmDelivery($oid, $f['buyer']);
        t_equal(\DB::fetch('SELECT status FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $f['sellerB']])['status'], 'disputed', 'B still disputed');
        t_equal(\DB::fetch('SELECT status FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $f['sellerA']])['status'], 'released', 'A released');
    },
];
