<?php
// Security audit (December 2026): password reset links are stored as hashes, and sellers only see their own lines of an order.
use IqpBox\Repositories\PasswordResetRepository;
return [
    'a reset token is stored as a SHA-256 hash, never as the link itself' => function () {
        $f = t_db_reset_fixture();
        $r = new PasswordResetRepository();
        $token = bin2hex(random_bytes(24));
        $r->deleteForUser($f['buyer']);
        $r->create($f['buyer'], $token, 3600);
        $row = \DB::fetch('SELECT token FROM password_resets WHERE user_id=?', [$f['buyer']]);
        t_assert($row !== null, 'row saved');
        t_assert($row['token'] !== $token, 'the link token is not in the database');
        t_equal($row['token'], hash('sha256', $token), 'stored as its SHA-256');
        $hit = $r->findValid($token);
        t_equal((int)($hit['user_id'] ?? 0), $f['buyer'], 'the link still works');
        t_equal($r->findValid($row['token']), null, 'the stored hash itself does not work as a link');
        $r->deleteForUser($f['buyer']);
    },
    'an expired reset token does not work' => function () {
        $f = t_db_reset_fixture();
        $r = new PasswordResetRepository();
        $token = bin2hex(random_bytes(24));
        $r->deleteForUser($f['buyer']);
        $r->create($f['buyer'], $token, -60);
        t_equal($r->findValid($token), null, 'expired');
        $r->deleteForUser($f['buyer']);
    },
    'a seller sees only their own lines of a shared order; buyer and admin see all' => function () {
        $f = t_db_reset_fixture();
        $pa = $f['products']['sellerA'][0]; $pb = $f['products']['sellerB'][0];
        $ref = 'T-SEC-' . mt_rand(100000, 999999);
        $oid = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,?,0,?,"pending","pending")', [$ref, $f['buyer'], 2450, 2450]);
        \DB::insert('INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,?, "kg",?,?,?)', [$oid, $pa, $f['sellerA'], 'A item', 650, 1, 650]);
        \DB::insert('INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,?, "kg",?,?,?)', [$oid, $pb, $f['sellerB'], 'B item', 1800, 1, 1800]);
        $svc = new \IqpBox\Services\MarketplaceService();
        $names = fn(int $id, bool $admin, string $role) => array_column($svc->getOrder($ref, $id, $admin, $role)['items'] ?? [], 'product_name');
        t_equal($names($f['sellerA'], false, 'farmer'), ['A item'], 'seller A sees only A lines');
        t_equal($names($f['sellerB'], false, 'wholesaler'), ['B item'], 'seller B sees only B lines');
        t_equal($names($f['buyer'], false, 'buyer'), ['A item', 'B item'], 'buyer sees both');
        t_equal($names($f['admin'], true, 'admin'), ['A item', 'B item'], 'admin sees both');
        t_equal($svc->getOrder($ref, $f['buyer'] + 100000, false, 'buyer'), null, 'a stranger sees nothing');
        $ob = $svc->getOrder($ref, $f['sellerB'], false, 'wholesaler');
        t_equal($ob['total'], 1800.0, 'seller B sees the total of their own lines, not the whole order');
        t_equal($ob['product'], 'B item', 'seller B summary names their own item');
        t_equal($svc->getOrder($ref, $f['buyer'], false, 'buyer')['total'], 2450.0, 'the buyer sees the whole total');
        $row = fn(int $id, bool $admin, string $role) => array_values(array_filter($svc->listOrders($id, $admin, $role), fn($o) => $o['order_ref'] === $ref))[0] ?? null;
        $lb = $row($f['sellerB'], false, 'wholesaler');
        t_equal([$lb['total'] ?? null, $lb['product'] ?? null], [1800.0, 'B item'], 'seller B order list: own total and own item');
        $la = $row($f['sellerA'], false, 'farmer');
        t_equal([$la['total'] ?? null, $la['product'] ?? null], [650.0, 'A item'], 'seller A order list: own total and own item');
        t_equal($row($f['buyer'], false, 'buyer')['total'] ?? null, 2450.0, 'buyer order list: whole total');
        \DB::run('DELETE FROM order_items WHERE order_id=?', [$oid]); \DB::run('DELETE FROM orders WHERE id=?', [$oid]);
    },
    'line breaks cannot add e-mail headers (to, subject)' => function () {
        $mark = 'T-SEC-' . mt_rand(100000, 999999);
        sendEmail("nobody@test.local\r\nBcc: victim@example.com", "Hello $mark\r\nBcc: victim@example.com", 'body');
        $row = \DB::fetch('SELECT to_email, subject FROM email_log WHERE subject LIKE ? ORDER BY id DESC LIMIT 1', ['%' . $mark . '%']);
        t_assert($row !== null, 'logged');
        t_assert(!preg_match('/[\r\n]/', $row['to_email'] . $row['subject']), 'no line breaks left: ' . json_encode($row));
        \DB::run('DELETE FROM email_log WHERE subject LIKE ?', ['%' . $mark . '%']);
    },
];
