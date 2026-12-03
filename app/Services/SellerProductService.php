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

    /** The seller's own products, newest first, with their review status. */
    public static function mine(int $sellerId): array
    {
        return \DB::fetchAll(
            'SELECT p.id, p.name, p.slug, p.price, p.unit, p.moq, p.stock, p.status, p.image_path, p.created_at, c.name AS category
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
