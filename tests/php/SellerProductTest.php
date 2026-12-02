<?php
// Sellers list their own products (v11): saved as pending for staff review, never active straight away.
use IqpBox\Services\SellerProductService as SP;
require_once __DIR__ . '/EscrowTest.php';  // t_db_reset_fixture()
$cat = fn() => (int)\DB::fetch('SELECT id FROM categories WHERE active=1 ORDER BY id LIMIT 1')['id'];
$good = fn(array $over = []) => $over + ['name' => 'Test white garri ' . mt_rand(1000, 9999), 'category_id' => $cat(), 'price' => '45000', 'unit' => 'bag',
    'moq' => '2', 'stock' => '40', 'origin' => 'Ibadan, Oyo', 'description' => 'Sun-dried, sieved white garri in 50 kg bags.'];
$clean = function (int ...$ids) { foreach ($ids as $id) \DB::run('DELETE FROM products WHERE id=?', [$id]); };
$thrown = function (callable $f): string { try { $f(); } catch (\DomainException $e) { return $e->getMessage(); } return ''; };
return [
    'a seller lists a product: pending, theirs, with a slug and the photo' => function () use ($good, $clean) {
        $f = t_db_reset_fixture();
        $id = SP::create($f['sellerA'], 'farmer', $good(), 'uploads/products/x.jpg');
        $p = \DB::fetch('SELECT * FROM products WHERE id=?', [$id]);
        t_equal($p['status'], 'pending', 'waits for review');
        t_equal((int)$p['seller_id'], $f['sellerA'], 'owned by the seller');
        t_equal($p['image_path'], 'uploads/products/x.jpg', 'photo kept');
        t_equal((float)$p['price'], 45000.0, 'price');
        t_equal($p['listing_type'], 'company', 'goes to the shop');
        t_assert(preg_match('/^test-white-garri-\d+/', (string)$p['slug']) === 1, 'slug from the name');
        $clean($id);
    },
    'the same name twice gets two different slugs' => function () use ($good, $clean) {
        $f = t_db_reset_fixture();
        $in = $good(['name' => 'Test yam tubers same name']);
        $a = SP::create($f['sellerA'], 'farmer', $in, 'uploads/products/a.jpg');
        $b = SP::create($f['sellerA'], 'farmer', $in, 'uploads/products/b.jpg');
        $s = \DB::fetchAll('SELECT slug FROM products WHERE id IN (?,?)', [$a, $b]);
        t_assert($s[0]['slug'] !== $s[1]['slug'], 'distinct slugs');
        $clean($a, $b);
    },
    'input cannot make a product active or give it to someone else' => function () use ($good, $clean) {
        $f = t_db_reset_fixture();
        $id = SP::create($f['sellerA'], 'farmer', $good(['status' => 'active', 'seller_id' => $f['sellerB'], 'listing_type' => 'b2b']), 'uploads/products/x.jpg');
        $p = \DB::fetch('SELECT status, seller_id FROM products WHERE id=?', [$id]);
        t_equal($p['status'], 'pending', 'still pending');
        t_equal((int)$p['seller_id'], $f['sellerA'], 'still theirs');
        $clean($id);
    },
    'buyers cannot list' => function () use ($good, $thrown) {
        $f = t_db_reset_fixture();
        t_assert($thrown(fn() => SP::create($f['buyer'], 'buyer', $good(), 'uploads/products/x.jpg')) !== '', 'refused');
    },
    'bad input is refused with a reason' => function () use ($good, $thrown) {
        $f = t_db_reset_fixture();
        foreach ([['price' => '0'], ['price' => 'abc'], ['name' => 'ab'], ['category_id' => 999999], ['unit' => ''], ['moq' => '0'], ['stock' => '-1']] as $bad) {
            t_assert($thrown(fn() => SP::create($f['sellerA'], 'farmer', $good($bad), 'uploads/products/x.jpg')) !== '', 'refused: ' . json_encode($bad));
        }
        t_assert($thrown(fn() => SP::create($f['sellerA'], 'farmer', $good(), null)) !== '', 'a photo is required');
    },
    "mine lists the seller's own products with their status, and no one else's" => function () use ($good, $clean) {
        $f = t_db_reset_fixture();
        $id = SP::create($f['sellerA'], 'farmer', $good(), 'uploads/products/x.jpg');
        $mine = SP::mine($f['sellerA']);
        $row = array_values(array_filter($mine, fn($r) => (int)$r['id'] === $id));
        t_equal(count($row), 1, 'listed');
        t_equal($row[0]['status'], 'pending', 'status shown');
        t_assert(!in_array($id, array_map(fn($r) => (int)$r['id'], SP::mine($f['sellerB'])), true), 'not in another seller\'s list');
        $clean($id);
    },
];
