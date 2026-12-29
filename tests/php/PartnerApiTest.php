<?php
// Partner API (v12 Later): read-only product and price data for partners (buyers' systems, aggregators) with a key
// staff create in Admin → Partners. The key is shown once and only its hash is stored; revoked keys stop working.
use IqpBox\Services\PartnerApiService as PA;
return [
    'a key is shown once, stored only as a hash, and can be revoked' => function () {
        [$id, $key] = PA::createKey('Test aggregator', ['products', 'prices'], 1);
        t_assert(str_starts_with($key, 'iqp_') && strlen($key) === 44, $key);
        t_assert(!\DB::fetch('SELECT id FROM api_keys WHERE key_hash=?', [$key]), 'plain key not stored');
        $k = PA::auth($key); t_equal([$k['id'] ?? 0, $k['scopes'] ?? []], [$id, ['products', 'prices']], 'key works');
        t_equal(PA::auth('iqp_' . str_repeat('0', 40)), null, 'unknown key');
        PA::revoke($id, 1);
        t_equal(PA::auth($key), null, 'revoked');
    },
    'products show only live listings with public fields' => function () {
        $i = t_db_reset_fixture();
        $rows = PA::products(['limit' => 500]);
        t_assert(count($rows) > 0, 'some products');
        $keys = array_keys($rows[0]);
        foreach (['seller_id', 'seller_email', 'cost', 'phone'] as $bad) t_assert(!in_array($bad, $keys, true), 'no ' . $bad);
        t_assert(!array_filter($rows, fn($r) => $r['url'] === '' || !str_contains($r['url'], '/product/')), 'each has a page link');
        $pid = (int)$i['products']['sellerA'][0]; \DB::run('UPDATE products SET status="pending" WHERE id=?', [$pid]);
        t_assert(!array_filter(PA::products(['limit' => 500]), fn($r) => (int)$r['id'] === $pid), 'pending product hidden');
        \DB::run('UPDATE products SET status="active" WHERE id=?', [$pid]);
    },
    'prices never include estimates' => function () {
        foreach (PA::prices() as $p) t_assert($p['confidence'] !== 'estimate', json_encode($p));
        t_assert(true, 'ok');
    },
    'business totals: needs its own scope, counts only, no personal data' => function () {
        $i = t_db_reset_fixture();
        [$id, $key] = PA::createKey('IQP assistant test', ['business'], 1);
        t_equal(PA::auth($key)['scopes'] ?? [], ['business'], 'business scope kept');
        [, $plain] = PA::createKey('Products only', ['products'], 1);
        t_assert(!in_array('business', PA::auth($plain)['scopes'], true), 'products key cannot read business');
        // a paid order today, an unpaid one (not counted), and a paid delivered one (not pending)
        $ref = 't-biz-' . bin2hex(random_bytes(3));
        $paid = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref . 'a', $i['buyer'], 12500, 'processing', 'paid']);
        \DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref . 'b', $i['buyer'], 99999, 'pending', 'unpaid']);
        \DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref . 'c', $i['buyer'], 7500, 'delivered', 'paid']);
        $before = PA::business('orders', 'today');
        foreach (['count', 'value_ngn', 'pending'] as $k) t_assert(is_int($before[$k]), "$k is a whole number");
        \DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref . 'd', $i['buyer'], 1000, 'shipped', 'paid']);
        $after = PA::business('orders', 'today');
        t_equal([$after['count'] - $before['count'], $after['value_ngn'] - $before['value_ngn'], $after['pending'] - $before['pending']], [1, 1000, 1], 'a new paid order counts');
        t_assert(PA::business('orders', 'month')['count'] >= $after['count'], 'month includes today');
        // rider jobs, payouts, disputes: whole numbers only
        $j = PA::business('rider-jobs', 'today');
        t_equal(array_keys($j), ['open', 'accepted', 'picked_up', 'delivered_today'], 'rider job fields');
        $p = PA::business('payouts', 'week');
        t_equal(array_keys($p), ['count', 'total_ngn'], 'payout fields');
        $d = PA::business('disputes', 'today');
        t_equal(array_keys($d), ['pending'], 'dispute fields');
        foreach ([$j, $p, $d] as $r) foreach ($r as $k => $v) t_assert(is_int($v), "$k is a whole number");
        // nothing personal in any reply
        $all = json_encode([$after, $j, $p, $d]);
        foreach (['Bola', 'test.local', 'account_number', 'phone', $ref] as $bad) t_assert(!str_contains($all, $bad), 'no ' . $bad);
        // bad input
        foreach ([['orders', 'year'], ['users', 'today']] as [$t, $per]) {
            try { PA::business($t, $per); t_assert(false, "$t/$per should fail"); } catch (\DomainException $e) { t_assert(true, 'ok'); }
        }
        \DB::run('DELETE FROM orders WHERE order_ref LIKE ?', [$ref . '%']);
        PA::revoke($id, 1);
    },
];
