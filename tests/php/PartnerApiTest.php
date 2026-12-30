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
    'business top products: best and slow sellers, names and totals only' => function () {
        $i = t_db_reset_fixture();
        $ref = 't-top-' . bin2hex(random_bytes(3));
        [$sold, $other] = [$i['products']['sellerA'][0], $i['products']['sellerB'][1]];
        $o = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref, $i['buyer'], 4550, 'processing', 'paid']);
        \DB::insert('INSERT INTO order_items (order_id,product_id,seller_id,product_name,price,qty,subtotal) VALUES (?,?,?,?,?,?,?)', [$o, $sold, $i['sellerA'], 'Test sellerA item 0', 650, 7, 4550]);
        $u = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref . 'u', $i['buyer'], 900, 'pending', 'unpaid']);
        \DB::insert('INSERT INTO order_items (order_id,product_id,seller_id,product_name,price,qty,subtotal) VALUES (?,?,?,?,?,?,?)', [$u, $other, $i['sellerB'], 'Test sellerB item 1', 900, 1, 900]);
        $t = PA::business('top-products', 'week');
        t_equal(array_keys($t), ['top', 'slow'], 'top-products fields');
        $hit = array_values(array_filter($t['top'], fn($r) => $r['name'] === 'Test sellerA item 0'))[0] ?? null;
        t_assert($hit && $hit['qty'] >= 7 && $hit['value_ngn'] >= 4550, 'paid sale counted: ' . json_encode($hit));
        foreach ($t['top'] as $r) t_equal(array_keys($r), ['name', 'qty', 'value_ngn'], 'top row fields');
        foreach ($t['slow'] as $r) t_equal(array_keys($r), ['name', 'stock', 'days_listed'], 'slow row fields');
        t_assert(!in_array('Test sellerA item 0', array_column($t['slow'], 'name'), true), 'a product that sold is not slow');
        t_assert(count($t['top']) <= 5 && count($t['slow']) <= 5, 'five at most');
        $all = json_encode($t);
        foreach (['Bola', 'Amaka', 'test.local', $ref] as $bad) t_assert(!str_contains($all, $bad), 'no ' . $bad);
        \DB::run('DELETE FROM orders WHERE order_ref LIKE ?', [$ref . '%']);
    },
    'support scope: open dispute details with first names only, no contacts' => function () {
        $i = t_db_reset_fixture();
        [$id, $key] = PA::createKey('IQP assistant support test', ['support'], 1);
        t_equal(PA::auth($key)['scopes'] ?? [], ['support'], 'support scope kept');
        $ref = 't-dsp-' . bin2hex(random_bytes(3));
        $o = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status,shipping_phone,shipping_addr) VALUES (?,?,?,?,?,?,?)',
            [$ref, $i['buyer'], 6500, 'shipped', 'paid', '08031234567', '12 Secret Close']);
        \DB::insert('INSERT INTO order_items (order_id,product_id,seller_id,product_name,price,qty,subtotal) VALUES (?,?,?,?,?,?,?)', [$o, $i['products']['sellerA'][0], $i['sellerA'], 'Test sellerA item 0', 650, 10, 6500]);
        $open = (int)\DB::insert('INSERT INTO disputes (order_id,opened_by,against_user_id,category,subject,description,status) VALUES (?,?,?,?,?,?,?)',
            [$o, $i['buyer'], $i['sellerA'], 'not_received', 'Tomatoes never came', 'Paid on Monday, nothing yet.', 'open']);
        $done = (int)\DB::insert('INSERT INTO disputes (order_id,opened_by,against_user_id,category,subject,status) VALUES (?,?,?,?,?,?)',
            [$o, $i['buyer'], $i['sellerA'], 'other', 'Old one', 'resolved']);
        $list = PA::openDisputes();
        $d = array_values(array_filter($list, fn($r) => $r['id'] === $open))[0] ?? null;
        t_assert($d !== null, 'open dispute listed');
        t_assert(!in_array($done, array_column($list, 'id'), true), 'resolved dispute left out');
        t_equal(array_keys($d), ['id', 'order_ref', 'category', 'subject', 'description', 'status', 'opened_at', 'opened_by', 'against', 'order_total_ngn', 'items'], 'dispute fields');
        t_equal($d['opened_by'], ['role' => 'buyer', 'first_name' => 'Bola'], 'buyer first name only');
        t_equal($d['against'], ['role' => 'seller', 'first_name' => 'Amaka'], 'seller first name only');
        t_equal($d['items'], [['name' => 'Test sellerA item 0', 'qty' => 10]], 'items');
        t_equal([$d['order_ref'], $d['order_total_ngn'], $d['subject']], [$ref, 6500, 'Tomatoes never came'], 'order and report');
        $all = json_encode($list);
        foreach (['Buyer', 'SellerA', 'test.local', '0803', 'Secret Close'] as $bad) t_assert(!str_contains($all, $bad), 'no ' . $bad);
        \DB::run('DELETE FROM orders WHERE order_ref LIKE ?', [$ref . '%']);
        PA::revoke($id, 1);
    },
    'business escrow and people: whole-number totals only' => function () {
        $i = t_db_reset_fixture();
        $ref = 't-esc-' . bin2hex(random_bytes(3));
        $e0 = PA::business('escrow', 'week');
        t_equal(array_keys($e0), ['held_ngn', 'held_count', 'disputed_ngn', 'disputed_count', 'released_ngn'], 'escrow fields');
        $mk = fn($sfx, $t) => (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,total,status,payment_status) VALUES (?,?,?,?,?)', [$ref . $sfx, $i['buyer'], $t, 'processing', 'paid']);
        [$o1, $o2] = [$mk('a', 13000), $mk('b', 2500)];
        \DB::insert('INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status) VALUES (?,?,?,?,?,?,?)', [$o1, $i['buyer'], $i['sellerA'], 9000, 0, 9000, 'holding']);
        \DB::insert('INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status) VALUES (?,?,?,?,?,?,?)', [$o1, $i['buyer'], $i['sellerB'], 4000, 0, 4000, 'disputed']);
        \DB::insert('INSERT INTO escrow_wallets (order_id,buyer_id,seller_id,amount_total,amount_released,amount_held,status,updated_at) VALUES (?,?,?,?,?,?,?,NOW())', [$o2, $i['buyer'], $i['sellerA'], 2500, 2500, 0, 'released']);
        $e1 = PA::business('escrow', 'week');
        t_equal([$e1['held_ngn'] - $e0['held_ngn'], $e1['held_count'] - $e0['held_count']], [13000, 2], 'holding and disputed money is held');
        t_equal([$e1['disputed_ngn'] - $e0['disputed_ngn'], $e1['disputed_count'] - $e0['disputed_count']], [4000, 1], 'disputed part');
        t_equal($e1['released_ngn'] - $e0['released_ngn'], 2500, 'released this week');
        $pp = PA::business('people', 'month');
        t_equal(array_keys($pp), ['new_buyers', 'new_sellers', 'active_sellers', 'riders_approved', 'riders_online'], 'people fields');
        foreach (array_merge($e1, $pp) as $k => $v) t_assert(is_int($v), "$k is a whole number");
        t_assert($pp['active_sellers'] >= 2, 'fixture sellers counted');
        $all = json_encode([$e1, $pp]);
        foreach (['Bola', 'Amaka', 'test.local', $ref] as $bad) t_assert(!str_contains($all, $bad), 'no ' . $bad);
        \DB::run('DELETE FROM orders WHERE order_ref LIKE ?', [$ref . '%']);
    },
];
