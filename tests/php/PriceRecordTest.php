<?php
// Researched market prices (v12 Next): applied by slug, every change recorded with its source,
// estimates never go live by themselves, and re-running changes nothing.
use IqpBox\Services\PriceRecordService as PR;
$fx = function () {
    $ids = t_db_reset_fixture();
    $mk = function (string $slug, string $status, float $price, string $img) use ($ids) {
        \DB::run('DELETE FROM price_records WHERE slug=?', [$slug]); \DB::run('DELETE FROM products WHERE slug=?', [$slug]);
        return (int)\DB::insert('INSERT INTO products (seller_id,name,slug,price,unit,stock,status,image_path) VALUES (?,?,?,?, "kg",10,?,?)',
            [$ids['sellerA'], 'Price test ' . $slug, $slug, $price, $status, $img]);
    };
    return ['a' => $mk('t-pr-quoted', 'pending', 0, 'uploads/products/x.jpg'), 'b' => $mk('t-pr-estimate', 'pending', 0, 'uploads/products/y.jpg'),
            'c' => $mk('t-pr-live', 'active', 650, 'uploads/products/z.jpg'), 'd' => $mk('t-pr-rejected', 'rejected', 0, 'uploads/products/w.jpg')];
};
$prFile = ['researched' => '2026-12-04', 'sources' => ['s1' => ['title' => 'Survey', 'url' => 'https://example.org/s', 'date' => '2026-11-22']],
    'prices' => [
        ['slug' => 't-pr-quoted', 'unit' => 'kg', 'price' => 480, 'confidence' => 'derived', 'source' => 's1', 'basis' => '50kg bag ₦24,000'],
        ['slug' => 't-pr-estimate', 'unit' => 'kg', 'price' => 900, 'confidence' => 'estimate', 'source' => null, 'basis' => 'no source'],
        ['slug' => 't-pr-live', 'unit' => 'kg', 'price' => 40, 'confidence' => 'quoted', 'source' => 's1', 'basis' => '₦40,000 per tonne'],
        ['slug' => 't-pr-rejected', 'unit' => 'kg', 'price' => 100, 'confidence' => 'quoted', 'source' => 's1', 'basis' => 'x'],
        ['slug' => 't-pr-not-here', 'unit' => 'kg', 'price' => 100, 'confidence' => 'quoted', 'source' => 's1', 'basis' => 'x'],
    ]];
$price = fn(int $id) => (float)\DB::fetch('SELECT price FROM products WHERE id=?', [$id])['price'];
$status = fn(int $id) => \DB::fetch('SELECT status FROM products WHERE id=?', [$id])['status'];
return [
    'prices are set by slug and each one is recorded with its source' => function () use ($fx, $prFile, $price) {
        $ids = $fx(); $r = PR::apply($prFile, ['activate' => false]);
        t_equal($price($ids['a']), 480.0, 'pending product priced'); t_equal($price($ids['c']), 40.0, 'live product corrected');
        $rec = \DB::fetch('SELECT * FROM price_records WHERE product_id=? ORDER BY id DESC LIMIT 1', [$ids['a']]);
        t_equal([$rec['source_url'], $rec['confidence'], $rec['source_date']], ['https://example.org/s', 'derived', '2026-11-22'], 'source kept');
        t_assert(in_array('t-pr-not-here', $r['not_found'], true), 'missing slug reported');
    },
    'a rejected listing is left alone' => function () use ($fx, $prFile, $price, $status) {
        $ids = $fx(); PR::apply($prFile, ['activate' => true]);
        t_equal([$price($ids['d']), $status($ids['d'])], [0.0, 'rejected'], 'untouched');
    },
    'with activate, sourced prices go live but estimates stay pending' => function () use ($fx, $prFile, $status) {
        $ids = $fx(); PR::apply($prFile, ['activate' => true]);
        t_equal($status($ids['a']), 'active', 'sourced goes live'); t_equal($status($ids['b']), 'pending', 'estimate waits for staff');
    },
    'running twice adds no duplicate records' => function () use ($fx, $prFile) {
        $ids = $fx(); PR::apply($prFile, []); $n = (int)\DB::fetch('SELECT COUNT(*) n FROM price_records WHERE product_id=?', [$ids['a']])['n'];
        $r = PR::apply($prFile, []); t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM price_records WHERE product_id=?', [$ids['a']])['n'], $n, 'same');
        t_equal($r['changed'], 0, 'nothing changed the second time');
    },
    'a markup is added on top and rounded to the naira' => function () use ($fx, $prFile, $price) {
        $ids = $fx(); PR::apply($prFile, ['markup' => 10]);
        t_equal($price($ids['a']), 528.0, '480 + 10%');
        t_equal((float)\DB::fetch('SELECT price FROM price_records WHERE product_id=? ORDER BY id DESC LIMIT 1', [$ids['a']])['price'], 480.0, 'record keeps the market price');
    },
    'dry run changes nothing' => function () use ($fx, $prFile, $price) {
        $ids = $fx(); $r = PR::apply($prFile, ['dry_run' => true]);
        t_equal($price($ids['a']), 0.0, 'unchanged'); t_assert($r['changed'] >= 2, 'but reports what would change');
    },
    'bad files are refused' => function () {
        foreach ([['prices' => [['slug' => 'x', 'price' => -1, 'confidence' => 'quoted', 'source' => null]]],
                  ['prices' => [['slug' => 'x', 'price' => 5, 'confidence' => 'made-up', 'source' => null]]],
                  ['sources' => [], 'prices' => [['slug' => 'x', 'price' => 5, 'confidence' => 'quoted', 'source' => 'nope']]]] as $bad) {
            $threw = false; try { PR::apply($bad, []); } catch (\InvalidArgumentException $e) { $threw = true; } t_assert($threw, json_encode($bad));
        }
    },
    'staff price checks are recorded without changing the shop price; vague ones are refused' => function () use ($fx, $price) {
        $ids = $fx(); $sid = t_db_reset_fixture()['superadmin'];
        $id = PR::recordCheck($ids['a'], 520, 'Bodija market, 3 Dec, three sellers', 'Oyo', $sid);
        $rec = \DB::fetch('SELECT confidence, price, region, recorded_by FROM price_records WHERE id=?', [$id]);
        t_equal([$rec['confidence'], (float)$rec['price'], $rec['region'], (int)$rec['recorded_by']], ['checked', 520.0, 'Oyo', $sid], 'saved');
        t_equal($price($ids['a']), 0.0, 'shop price unchanged');
        foreach ([[0, 'Bodija market'], [500, 'x'], [500, 'Bodija market', 'http://insecure.example']] as $bad) {
            $threw = false; try { PR::recordCheck($ids['a'], $bad[0], $bad[1], null, $sid, $bad[2] ?? null); } catch (\InvalidArgumentException $e) { $threw = true; }
            t_assert($threw, json_encode($bad) . ' refused');
        }
    },
    'the public list leaves estimates out' => function () use ($fx, $prFile) {
        $ids = $fx(); PR::apply($prFile, []);
        $slugs = array_column(PR::latest(false), 'slug');
        t_assert(in_array('t-pr-quoted', $slugs, true), 'sourced shown'); t_assert(!in_array('t-pr-estimate', $slugs, true), 'estimate hidden');
        t_assert(in_array('t-pr-estimate', array_column(PR::latest(true), 'slug'), true), 'staff list includes it');
    },
    '(cleanup)' => function () { \DB::run("DELETE FROM products WHERE slug LIKE 't-pr-%'"); \DB::run("DELETE FROM price_records WHERE slug LIKE 't-pr-%'"); t_assert(true, ''); },
];
