<?php
// Tiny test helpers for tests/php/*Test.php. Local database only (APP_ENV must be local).
if (php_sapi_name() !== 'cli') { exit; }
require_once dirname(__DIR__, 2) . '/config/helpers.php';
if (getenv('APP_ENV') !== 'local') { fwrite(STDERR, "Refusing: APP_ENV is not local\n"); exit(2); }

final class TFail extends \Exception {}
function t_assert(bool $ok, string $msg): void { if (!$ok) throw new TFail($msg); }
function t_equal(mixed $a, mixed $b, string $msg): void {
    if ($a !== $b) throw new TFail($msg . ' — expected ' . var_export($b, true) . ', got ' . var_export($a, true));
}
/** Creates (or reuses) fixture accounts and products. Returns ids. Safe to call many times. */
function t_db_reset_fixture(): array {
    $pw = password_hash('LocalTestPass123!', PASSWORD_BCRYPT, ['cost' => 4]);
    $mk = function (string $email, string $name, string $role) use ($pw): int {
        $r = \DB::fetch('SELECT id FROM users WHERE email=?', [$email]);
        if ($r) { \DB::run('UPDATE users SET role=?, status="active", password=? WHERE id=?', [$role, $pw, $r['id']]); return (int)$r['id']; }
        return (int)\DB::insert('INSERT INTO users (name,email,password,role,status,verified) VALUES (?,?,?,?, "active",1)', [$name, $email, $pw, $role]);
    };
    $ids = [
        'superadmin' => $mk('t-super@test.local', 'Tess Super', 'superadmin'),
        'admin' => $mk('t-admin@test.local', 'Ade Admin', 'admin'),
        'buyer' => $mk('t-buyer@test.local', 'Bola Buyer', 'buyer'),
        'sellerA' => $mk('t-sellera@test.local', 'Amaka SellerA', 'farmer'),
        'sellerB' => $mk('t-sellerb@test.local', 'Bello SellerB', 'wholesaler'),
    ];
    foreach (['sellerA' => [650, 1800], 'sellerB' => [1800, 900]] as $who => $prices) {
        foreach ($prices as $i => $price) {
            $slug = 't-' . strtolower($who) . '-' . $i;
            $p = \DB::fetch('SELECT id FROM products WHERE slug=?', [$slug]);
            if ($p) { \DB::run('UPDATE products SET stock=50, price=?, status="active" WHERE id=?', [$price, $p['id']]); $pid = (int)$p['id']; }
            else { $pid = (int)\DB::insert('INSERT INTO products (seller_id,name,slug,price,unit,stock,status) VALUES (?,?,?,?, "kg",50,"active")', [$ids[$who], "Test $who item $i", $slug, $price]); }
            $ids['products'][$who][] = $pid;
        }
    }
    // seller A has a stall in the first market (for world and paid-ad tests)
    if (!\DB::fetch('SELECT id FROM world_stalls WHERE seller_id=?', [$ids['sellerA']])) {
        $m = \DB::fetch('SELECT id, slots FROM world_markets WHERE active=1 ORDER BY id LIMIT 1');
        if ($m) {
            $used = array_map('intval', array_column(\DB::fetchAll('SELECT slot FROM world_stalls WHERE market_id=?', [$m['id']]), 'slot'));
            $free = array_values(array_diff(range(0, max(0, (int)$m['slots'] - 1)), $used));
            if ($free) { \DB::run('INSERT INTO world_stalls (market_id,slot,seller_id,title) VALUES (?,?,?,?)', [$m['id'], $free[0], $ids['sellerA'], 'Amaka Test Produce']); }
        }
    }
    return $ids;
}
