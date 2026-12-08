<?php
// shared by v13 tests: a paid order for the fixture buyer from sellerA (one item, 2 units); returns [ids, orderId, ref, itemId]
if (!function_exists('v13_paid_order')) {
    function v13_paid_order(int $qty = 2): array {
        $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0];
        \DB::run('UPDATE products SET stock=500, status="active" WHERE id=?', [$pid]);
        $ref = 'T-V13-' . random_int(100000, 999999);
        $p = \DB::fetch('SELECT price FROM products WHERE id=?', [$pid]); $sub = (float)$p['price'] * $qty;
        $oid = (int)\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,?,0,?,'pending','unpaid')", [$ref, $i['buyer'], $sub, round($sub * 1.01, 2)]);
        $item = (int)\DB::insert("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,'V13 item','kg',?,?,?)", [$oid, $pid, $i['sellerA'], $p['price'], $qty, $sub]);
        $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
        \IqpBox\Services\PaymentVerifyService::settle($o, 'paystack', 'V13-' . $ref);
        return [$i, $oid, $ref, $item];
    }
    function v13_throws(callable $f, string $needle): void {
        try { $f(); } catch (\DomainException $e) { t_assert(str_contains($e->getMessage(), $needle), 'expected "' . $needle . '", got: ' . $e->getMessage()); return; }
        t_assert(false, 'no error for ' . $needle);
    }
}
return [];
