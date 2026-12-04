<?php
// Sellers edit their own listings (v12): price, stock, MOQ and unit change at once; name, description, category,
// origin and photo on a live listing wait for staff, while the live listing stays as it was.
use IqpBox\Services\SellerProductService as SP;
$cat = fn(int $skip = 0) => (int)\DB::fetch('SELECT id FROM categories WHERE active=1 ORDER BY id LIMIT 1 OFFSET ' . $skip)['id'];
$thrown = function (callable $f): string { try { $f(); } catch (\DomainException $e) { return $e->getMessage(); } return ''; };
$fresh = function (int $seller, string $status) use ($cat): int {
    $slug = 't-edit-' . mt_rand(100000, 999999);
    return (int)\DB::insert('INSERT INTO products (seller_id, listing_type, category_id, name, slug, description, price, unit, moq, stock, origin, image, image_path, status)
        VALUES (?, "company", ?, "Test edit garri", ?, "Old words", 40000, "bag", 2, 30, "Ibadan, Oyo", "", "uploads/products/t-old.jpg", ?)', [$seller, $cat(), $slug, $status]);
};
$row = fn(int $id) => \DB::fetch('SELECT * FROM products WHERE id=?', [$id]);
$purge = function () { \DB::run("DELETE FROM products WHERE slug LIKE 't-edit-%'"); foreach (glob(dirname(__DIR__, 2) . '/uploads/products/t-reject-*') ?: [] as $f) @unlink($f); };
return [
    '(setup) remove test listings left by an earlier interrupted run' => function () use ($purge) { $purge(); t_assert(true, ''); },
    'price, stock, MOQ and unit change at once on a live listing' => function () use ($fresh, $row) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'active');
        $r = SP::update($f['sellerA'], 'farmer', $id, ['price' => '42,500', 'stock' => '12', 'moq' => '3', 'unit' => 'bag'], null);
        $p = $row($id);
        t_equal([(float)$p['price'], (int)$p['stock'], (int)$p['moq'], $p['status']], [42500.0, 12, 3, 'active'], 'applied, still live');
        t_equal($r['waiting'], false, 'nothing waits for staff');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    'name, description, category, origin and photo on a live listing wait for staff' => function () use ($fresh, $row, $cat) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'active');
        $r = SP::update($f['sellerA'], 'farmer', $id, ['name' => 'Test edit garri yellow', 'description' => 'New words', 'category_id' => (string)$cat(1), 'origin' => 'Oyo, Oyo', 'price' => '41000'], 'uploads/products/t-new.jpg');
        $p = $row($id);
        t_equal([$p['name'], $p['description'], $p['image_path'], $p['status']], ['Test edit garri', 'Old words', 'uploads/products/t-old.jpg', 'active'], 'live listing unchanged');
        t_equal((float)$p['price'], 41000.0, 'the price in the same form still applies at once');
        $pc = json_decode((string)$p['pending_changes'], true);
        t_equal([$pc['name'] ?? '', $pc['description'] ?? '', (int)($pc['category_id'] ?? 0), $pc['origin'] ?? ''], ['Test edit garri yellow', 'New words', $cat(1), 'Oyo, Oyo'], 'changes kept for review');
        t_equal($p['pending_image'], 'uploads/products/t-new.jpg', 'new photo kept for review');
        t_equal($r['waiting'], true, 'the seller is told it waits');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    'on a listing still waiting for its first review, every change applies at once' => function () use ($fresh, $row) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'pending');
        SP::update($f['sellerA'], 'farmer', $id, ['name' => 'Test edit garri renamed'], 'uploads/products/t-new2.jpg');
        $p = $row($id);
        t_equal([$p['name'], $p['image_path'], $p['pending_changes']], ['Test edit garri renamed', 'uploads/products/t-new2.jpg', null], 'applied directly');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    'staff approve the waiting changes' => function () use ($fresh, $row) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'active');
        SP::update($f['sellerA'], 'farmer', $id, ['name' => 'Test edit garri approved', 'origin' => 'Kano, Kano'], null);
        SP::decideChanges($id, true, $f['admin']);
        $p = $row($id);
        t_equal([$p['name'], $p['origin'], $p['pending_changes'], $p['pending_image']], ['Test edit garri approved', 'Kano, Kano', null, null], 'applied and cleared');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    'staff reject the waiting changes: nothing changes and the waiting photo is removed' => function () use ($fresh, $row) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'active');
        $dir = dirname(__DIR__, 2) . '/uploads/products'; @mkdir($dir, 0755, true);
        $img = 'uploads/products/t-reject-' . mt_rand(1000, 9999) . '.jpg'; file_put_contents(dirname(__DIR__, 2) . '/' . $img, 'x');
        SP::update($f['sellerA'], 'farmer', $id, ['name' => 'Test edit garri rejected'], $img);
        SP::decideChanges($id, false, $f['admin']);
        $p = $row($id);
        t_equal([$p['name'], $p['pending_changes'], $p['pending_image']], ['Test edit garri', null, null], 'unchanged and cleared');
        t_assert(!file_exists(dirname(__DIR__, 2) . '/' . $img), 'waiting photo deleted');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    'a seller cannot edit someone else\'s listing, and bad values are refused' => function () use ($fresh, $thrown) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'active');
        t_equal($thrown(fn() => SP::update($f['sellerB'], 'wholesaler', $id, ['price' => '1'], null)), 'Listing not found.', 'other seller');
        t_equal($thrown(fn() => SP::update($f['buyer'], 'buyer', $id, ['price' => '1'], null)), 'Listing not found.', 'buyer');
        t_assert($thrown(fn() => SP::update($f['sellerA'], 'farmer', $id, ['price' => '0'], null)) !== '', 'zero price refused');
        t_assert($thrown(fn() => SP::update($f['sellerA'], 'farmer', $id, ['stock' => '-3'], null)) !== '', 'negative stock refused');
        t_assert($thrown(fn() => SP::update($f['sellerA'], 'farmer', $id, ['name' => 'ab'], null)) !== '', 'short name refused');
        t_assert($thrown(fn() => SP::update($f['sellerA'], 'farmer', $id, ['category_id' => '999999'], null)) !== '', 'unknown category refused');
        \DB::run('UPDATE products SET status="rejected" WHERE id=?', [$id]);
        t_assert($thrown(fn() => SP::update($f['sellerA'], 'farmer', $id, ['price' => '100'], null)) !== '', 'a rejected listing cannot be edited');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    'an empty form changes nothing' => function () use ($fresh, $row, $thrown) {
        $f = t_db_reset_fixture(); $id = $fresh($f['sellerA'], 'active');
        t_equal($thrown(fn() => SP::update($f['sellerA'], 'farmer', $id, [], null)), 'Nothing to change.', 'refused');
        \DB::run('DELETE FROM products WHERE id=?', [$id]);
    },
    '(cleanup) no test listing is left on the shop' => function () use ($purge) {
        $purge(); t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM products WHERE slug LIKE 't-edit-%'")['n'], 0, 'none left');
        t_equal(glob(dirname(__DIR__, 2) . '/uploads/products/t-reject-*') ?: [], [], 'no test photo left');
    },
];
