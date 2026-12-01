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
];
