<?php

namespace IqpBox\Services;

/**
 * Sellers list their own produce (v11). A new listing is always saved as "pending": staff check it in
 * Admin → Products and set it active, and only then does it show in the shop, the sitemap and Farm World.
 * The seller, the status and the listing type are set here, never taken from the form.
 */
final class SellerProductService
{
    public const SELLER_ROLES = ['farmer', 'wholesaler', 'seller', 'admin', 'superadmin'];
    public const MAX_PENDING = 30;   // per seller, so one account cannot flood the review queue

    /** @return int the new product id */
    public static function create(int $sellerId, string $role, array $in, ?string $imagePath): int
    {
        if ($why = AuthService::phoneNotConfirmed($sellerId)) throw new \DomainException($why);
        if (!in_array($role, self::SELLER_ROLES, true)) throw new \DomainException('Only seller accounts can list products. Register as a farmer or wholesaler.');
        $name = trim(preg_replace('/\s+/', ' ', (string)($in['name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) throw new \DomainException('Give the product a name of 3 to 120 characters.');
        $cat = \DB::fetch('SELECT id FROM categories WHERE id=? AND active=1', [(int)($in['category_id'] ?? 0)]);
        if (!$cat) throw new \DomainException('Pick a category.');
        $price = self::num($in['price'] ?? null);
        if ($price === null || $price <= 0 || $price > 100000000) throw new \DomainException('Enter the price per unit in naira.');
        $unit = trim((string)($in['unit'] ?? ''));
        if ($unit === '' || mb_strlen($unit) > 20 || !preg_match('/^[\p{L}\p{N} .\/-]+$/u', $unit)) throw new \DomainException('Enter the unit you sell by, for example bag, kg or tuber.');
        $moq = self::num($in['moq'] ?? null);
        if ($moq === null || $moq <= 0 || $moq > 1000000) throw new \DomainException('Enter the minimum order, 1 or more.');
        $stockRaw = trim((string)($in['stock'] ?? ''));
        if (!preg_match('/^\d{1,7}$/', $stockRaw)) throw new \DomainException('Enter how many units you have in stock (a whole number, 0 or more).');
        $origin = mb_substr(trim((string)($in['origin'] ?? '')), 0, 80);
        if ($origin === '') throw new \DomainException('Say where the produce comes from, for example Ibadan, Oyo.');
        $desc = mb_substr(trim((string)($in['description'] ?? '')), 0, 2000);
        if (!$imagePath) throw new \DomainException('Add a photo of the produce. Buyers do not see listings without one.');
        $pending = (int)\DB::fetch('SELECT COUNT(*) n FROM products WHERE seller_id=? AND status="pending"', [$sellerId])['n'];
        if ($pending >= self::MAX_PENDING) throw new \DomainException('You have ' . $pending . ' listings waiting for review. Wait until staff have checked them.');

        $base = slugify($name) ?: 'product';
        $base = substr($base, 0, 100);
        $slug = $base;
        for ($i = 2; \DB::fetch('SELECT id FROM products WHERE slug=?', [$slug]); $i++) $slug = $base . '-' . $i;

        $id = (int)\DB::insert(
            'INSERT INTO products (seller_id, listing_type, category_id, name, slug, description, price, unit, moq, stock, origin, image, image_path, status)
             VALUES (?, "company", ?, ?, ?, ?, ?, ?, ?, ?, ?, "", ?, "pending")',
            [$sellerId, (int)$cat['id'], $name, $slug, $desc, $price, $unit, $moq, (int)$stockRaw, $origin, $imagePath]
        );
        if (function_exists('audit')) audit('product.create', 'products', $id, null, ['by' => 'seller', 'status' => 'pending']);
        return $id;
    }

    /** Fields a seller changes at once on a live listing, and fields staff check first. */
    public const INSTANT = ['price', 'stock', 'moq', 'unit'];
    public const REVIEWED = ['name', 'description', 'category_id', 'origin'];

    /**
     * A seller edits their own listing (v12). Price, stock, MOQ and unit apply at once. On a live (or paused) listing,
     * name, description, category, origin and photo wait in pending_changes for staff (Admin → Products → Changes
     * waiting) while buyers keep seeing the current listing; on a listing still waiting for its first review they
     * apply at once. Fields left out or blank are not changed.
     * @return array{waiting: bool}
     */
    public static function update(int $sellerId, string $role, int $productId, array $in, ?string $imagePath): array
    {
        $p = in_array($role, self::SELLER_ROLES, true)
            ? \DB::fetch('SELECT * FROM products WHERE id=? AND seller_id=?', [$productId, $sellerId]) : null;
        if (!$p) throw new \DomainException('Listing not found.');
        if (!in_array($p['status'], ['active', 'pending', 'inactive'], true)) {
            throw new \DomainException('This listing was turned down by staff. List it again as a new product.');
        }
        $has = fn(string $k) => array_key_exists($k, $in) && trim((string)$in[$k]) !== '';
        $now = [];
        if ($has('price')) $now['price'] = self::price($in['price']);
        if ($has('stock')) $now['stock'] = self::stock($in['stock']);
        if ($has('moq')) $now['moq'] = self::moq($in['moq']);
        if ($has('unit')) $now['unit'] = self::unit($in['unit']);
        $later = [];
        if ($has('name')) $later['name'] = self::name($in['name']);
        if (array_key_exists('description', $in)) $later['description'] = mb_substr(trim((string)$in['description']), 0, 2000);
        if ($has('category_id')) $later['category_id'] = self::category($in['category_id']);
        if ($has('origin')) $later['origin'] = self::origin($in['origin']);
        // only keep what really differs from the live listing
        foreach ($later as $k => $v) if ((string)$v === (string)$p[$k]) unset($later[$k]);
        foreach ($now as $k => $v) if ((string)$v === (string)$p[$k] || ($k === 'price' && (float)$v === (float)$p[$k])) unset($now[$k]);
        if (!$now && !$later && !$imagePath) throw new \DomainException('Nothing to change.');

        $waiting = false;
        if ($p['status'] === 'pending') {
            $now += $later;
            if ($imagePath) { $now['image_path'] = $imagePath; }
        } elseif ($later || $imagePath) {
            $pc = json_decode((string)($p['pending_changes'] ?? ''), true);
            $pc = array_merge(is_array($pc) ? $pc : [], $later);
            $pendingImage = $p['pending_image'];
            if ($imagePath) {
                if ($pendingImage && $pendingImage !== $imagePath) self::removeImage((string)$pendingImage, $productId);
                $pendingImage = $imagePath;
            }
            \DB::run('UPDATE products SET pending_changes=?, pending_image=?, pending_changes_at=NOW() WHERE id=?',
                [$pc ? json_encode($pc, JSON_UNESCAPED_UNICODE) : null, $pendingImage, $productId]);
            $waiting = true;
        }
        if ($now) {
            $set = implode(', ', array_map(fn($k) => "`$k`=?", array_keys($now)));
            \DB::run("UPDATE products SET $set WHERE id=?", [...array_values($now), $productId]);
            if (isset($now['image_path']) && $p['image_path'] && $p['image_path'] !== $now['image_path']) self::removeImage((string)$p['image_path'], $productId);
        }
        if (function_exists('audit')) audit('product.seller_edit', 'products', $productId, null, ['now' => $now, 'waiting' => array_keys($later) + ($imagePath ? ['photo'] : [])]);
        return ['waiting' => $waiting];
    }

    /** Staff approve or reject a seller's waiting changes. */
    public static function decideChanges(int $productId, bool $approve, int $adminId): void
    {
        $p = \DB::fetch('SELECT * FROM products WHERE id=?', [$productId]);
        if (!$p || ($p['pending_changes'] === null && $p['pending_image'] === null)) throw new \DomainException('No changes are waiting for this listing.');
        $pc = json_decode((string)($p['pending_changes'] ?? ''), true);
        $pc = is_array($pc) ? array_intersect_key($pc, array_flip(self::REVIEWED)) : [];
        if ($approve) {
            $set = $pc;
            if ($p['pending_image']) $set['image_path'] = $p['pending_image'];
            if ($set) {
                $cols = implode(', ', array_map(fn($k) => "`$k`=?", array_keys($set)));
                \DB::run("UPDATE products SET $cols, pending_changes=NULL, pending_image=NULL, pending_changes_at=NULL WHERE id=?", [...array_values($set), $productId]);
            } else {
                \DB::run('UPDATE products SET pending_changes=NULL, pending_image=NULL, pending_changes_at=NULL WHERE id=?', [$productId]);
            }
            if ($p['pending_image'] && $p['image_path'] && $p['image_path'] !== $p['pending_image']) self::removeImage((string)$p['image_path'], $productId);
            if ($p['pending_image'] && class_exists('\\IqpBox\\Services\\ImageVariants')) {
                $abs = dirname(__DIR__, 2) . '/' . ltrim((string)$p['pending_image'], '/');
                if (is_file($abs)) ImageVariants::make($abs);
            }
        } else {
            \DB::run('UPDATE products SET pending_changes=NULL, pending_image=NULL, pending_changes_at=NULL WHERE id=?', [$productId]);
            if ($p['pending_image']) self::removeImage((string)$p['pending_image'], $productId);
        }
        if (function_exists('audit')) audit($approve ? 'product.changes_approved' : 'product.changes_rejected', 'products', $productId, $p, ['by' => $adminId]);
        if (function_exists('createNotification')) {
            createNotification((int)$p['seller_id'], 'product', $approve ? 'Listing changes approved' : 'Listing changes not approved',
                $approve ? 'Your changes to "' . $p['name'] . '" are now live.' : 'Your changes to "' . $p['name'] . '" were not approved. The listing stays as it was; contact IQP staff for the reason.');
        }
    }

    /** Delete an uploaded product photo and its WebP sizes, unless another listing still uses it. */
    private static function removeImage(string $path, int $productId): void
    {
        $path = ltrim($path, '/');
        if (!str_starts_with($path, 'uploads/products/') || str_contains($path, '..')) return;
        if (\DB::fetch('SELECT id FROM products WHERE id<>? AND (image_path=? OR pending_image=?) LIMIT 1', [$productId, $path, $path])) return;
        $abs = dirname(__DIR__, 2) . '/' . $path;
        @unlink($abs);
        foreach (glob(preg_replace('/\.[a-z]+$/i', '', $abs) . '-*.webp') ?: [] as $v) @unlink($v);
    }

    private static function name($v): string
    {
        $name = trim(preg_replace('/\s+/', ' ', (string)$v));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 120) throw new \DomainException('Give the product a name of 3 to 120 characters.');
        return $name;
    }

    private static function category($v): int
    {
        $cat = \DB::fetch('SELECT id FROM categories WHERE id=? AND active=1', [(int)$v]);
        if (!$cat) throw new \DomainException('Pick a category.');
        return (int)$cat['id'];
    }

    private static function price($v): float
    {
        $price = self::num($v);
        if ($price === null || $price <= 0 || $price > 100000000) throw new \DomainException('Enter the price per unit in naira.');
        return $price;
    }

    private static function unit($v): string
    {
        $unit = trim((string)$v);
        if ($unit === '' || mb_strlen($unit) > 20 || !preg_match('/^[\p{L}\p{N} .\/-]+$/u', $unit)) throw new \DomainException('Enter the unit you sell by, for example bag, kg or tuber.');
        return $unit;
    }

    private static function moq($v): int
    {
        $s = trim((string)$v);
        if (!preg_match('/^\d{1,7}$/', $s) || (int)$s < 1) throw new \DomainException('Enter the minimum order as a whole number, 1 or more.');
        return (int)$s;
    }

    private static function stock($v): int
    {
        $s = trim((string)$v);
        if (!preg_match('/^\d{1,7}$/', $s)) throw new \DomainException('Enter how many units you have in stock (a whole number, 0 or more).');
        return (int)$s;
    }

    private static function origin($v): string
    {
        $origin = mb_substr(trim((string)$v), 0, 80);
        if ($origin === '') throw new \DomainException('Say where the produce comes from, for example Ibadan, Oyo.');
        return $origin;
    }

    /** The seller's own products, newest first, with their review status. */
    public static function mine(int $sellerId): array
    {
        return \DB::fetchAll(
            'SELECT p.id, p.name, p.slug, p.price, p.unit, p.moq, p.stock, p.status, p.image_path, p.created_at, c.name AS category,
                    p.category_id, p.description, p.origin, (p.pending_changes IS NOT NULL OR p.pending_image IS NOT NULL) AS changes_waiting
             FROM products p LEFT JOIN categories c ON c.id = p.category_id WHERE p.seller_id = ? ORDER BY p.created_at DESC, p.id DESC LIMIT 200',
            [$sellerId]
        );
    }

    private static function num($v): ?float
    {
        $s = str_replace([',', ' ', '₦'], '', trim((string)$v));
        return is_numeric($s) ? round((float)$s, 2) : null;
    }
}
