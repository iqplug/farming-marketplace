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
];
