<?php
// Idempotent catalog seeder: categories + company seller + products from database/catalog.json.
//   php scripts/seed_catalog.php [--dry-run]
// Safe to re-run: upserts by slug/email, never deletes, never touches orders/carts.
// Env: COMPANY_SELLER_EMAIL (default in catalog.json), COMPANY_SELLER_PASSWORD (optional; otherwise the
//      seller gets a random password nobody knows, i.e. a locked listing account that you manage via admin).
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/database.php';

$dry = in_array('--dry-run', $argv, true);
$root = dirname(__DIR__);
$cat = json_decode((string)file_get_contents($root . '/database/catalog.json'), true);
if (!is_array($cat)) { fwrite(STDERR, "catalog.json invalid: " . json_last_error_msg() . "\n"); exit(1); }

// ── resolve images: catalog "image" if the file exists, else assets/products/<slug>.(jpg|jpeg|png|webp) ──
// Products with no image file or no real price (>0) are seeded as 'pending' (hidden from the storefront).
foreach ($cat['products'] as &$p) {
    $found = null;
    if (!empty($p['image']) && is_file($root . '/' . $p['image'])) $found = $p['image'];
    else foreach (['jpg','jpeg','png','webp'] as $ext) { if (is_file("$root/assets/products/{$p['slug']}.$ext")) { $found = "assets/products/{$p['slug']}.$ext"; break; } }
    $p['image'] = $found ?: '';
    $p['_live'] = $found && (float)$p['price'] > 0 && stripos((string)($p['image_flag'] ?? ''), 'BLOCKER') === false;
}
unset($p);
$pendingCount = count(array_filter($cat['products'], fn($p) => !$p['_live']));

$hasListing = (bool)DB::fetch("SELECT 1 AS x FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='products' AND COLUMN_NAME='listing_type'");
if (!$hasListing) echo "NOTE: products.listing_type missing: run database/migration_v57_listing_type.sql for the company/B2B split.\n";

if ($dry) { echo "[dry-run] would seed " . count($cat['categories']) . " categories, 1 seller, " . count($cat['products']) . " products\n"; exit(0); }

$db = DB::conn(); $db->beginTransaction();
try {
    // categories
    $catId = [];
    foreach ($cat['categories'] as $c) {
        $row = DB::fetch('SELECT id FROM categories WHERE slug=?', [$c['slug']]);
        if ($row) { DB::run('UPDATE categories SET name=?, icon=?, sort_order=?, active=1 WHERE id=?', [$c['name'], $c['icon'], $c['sort'], $row['id']]); $catId[$c['slug']] = (int)$row['id']; }
        else      { $catId[$c['slug']] = (int)DB::insert('INSERT INTO categories(name,slug,icon,active,sort_order) VALUES(?,?,?,1,?)', [$c['name'], $c['slug'], $c['icon'], $c['sort']]); }
    }
    // company seller
    $s = $cat['seller']; $email = strtolower(getenv($s['email_env']) ?: $s['email_default']);
    $u = DB::fetch('SELECT id FROM users WHERE email=?', [$email]);
    if ($u) { $sellerId = (int)$u['id']; echo "Seller exists: <$email> #$sellerId (password untouched)\n"; }
    else {
        $pw = getenv('COMPANY_SELLER_PASSWORD') ?: bin2hex(random_bytes(16));
        $sellerId = (int)DB::insert('INSERT INTO users(name,email,password,role,avatar,verified,status) VALUES(?,?,?,?,?,1,"active")',
            [$s['name'], $email, password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]), $s['role'], $s['avatar']]);
        echo "Seller created: <$email> #$sellerId " . (getenv('COMPANY_SELLER_PASSWORD') ? '(password from env)' : '(random locked password: set one with scripts/create_admin.php if you want to log in as it)') . "\n";
    }
    // products
    $new = $upd = 0;
    foreach ($cat['products'] as $p) {
        $cid = $catId[$p['category']] ?? null;
        if (!$cid) throw new RuntimeException("Unknown category '{$p['category']}' for {$p['slug']}");
        $vals = [$cid, $p['name'], $p['description'], $p['price'], $p['unit'], $p['moq'], $p['stock'], $p['origin'], $p['emoji'], $p['image'],
                 $p['delivery_days'], $p['cert'] ?? null, $p['badge'] ?: null];
        $row = DB::fetch('SELECT id FROM products WHERE slug=?', [$p['slug']]);
        $status = $p['_live'] ? 'active' : 'pending';
        if ($row && (float)$p['price'] <= 0) {
            // placeholder slot: never overwrite price/stock/status an admin may have set
            DB::run('UPDATE products SET category_id=?,name=?,description=?,unit=?,moq=?,origin=?,image=?,image_path=COALESCE(NULLIF(?,\'\'),image_path) WHERE id=?', [$cid,$p['name'],$p['description'],$p['unit'],$p['moq'],$p['origin'],$p['emoji'],$p['image'],$row['id']]);
            $id = (int)$row['id']; $upd++;
        } elseif ($row) {
            DB::run('UPDATE products SET category_id=?,name=?,description=?,price=?,unit=?,moq=?,stock=?,origin=?,image=?,image_path=?,delivery_days=?,cert=?,badge=?,status=? WHERE id=?', array_merge($vals, [$status, $row['id']]));
            $id = (int)$row['id']; $upd++;
        } else {
            $id = (int)DB::insert('INSERT INTO products(seller_id,category_id,name,slug,description,price,unit,moq,stock,origin,image,image_path,delivery_days,cert,badge,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                array_merge([$sellerId], [$cid, $p['name'], $p['slug'], $p['description'], $p['price'], $p['unit'], $p['moq'], $p['stock'], $p['origin'], $p['emoji'], $p['image'], $p['delivery_days'], $p['cert'] ?? null, $p['badge'] ?: null, $status]));
            $new++;
        }
        if ($hasListing) DB::run('UPDATE products SET listing_type="company" WHERE id=?', [$id]);
    }
    $db->commit();
    echo "Done: $new products created, $upd updated, " . count($catId) . " categories.\n";
    echo "$pendingCount products are PENDING (hidden): they need a real price > 0 and a photo. Run: php scripts/check_images.php\n";
    $flags = array_filter(array_map(fn($p) => isset($p['image_flag']) && stripos($p['image_flag'], 'BLOCKER') !== false ? $p['slug'] . ': ' . $p['image_flag'] : null, $cat['products']));
    foreach ($flags as $f) echo "⚠ $f\n";
} catch (Throwable $e) { $db->rollBack(); fwrite(STDERR, "Seed failed, rolled back: " . $e->getMessage() . "\n"); exit(1); }
