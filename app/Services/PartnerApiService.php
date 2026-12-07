<?php

namespace IqpBox\Services;

/**
 * Read-only partner API (v12 Later phase): api/v1/partner.php. Partners send X-API-Key with a key staff create in
 * Admin → Partners. The key is shown once; only its SHA-256 hash is kept (the existing api_keys table). Each key may
 * read "products" (live listings: name, price, unit, stock, category, page link) and/or "prices" (checked market prices
 * with source and date, never estimates). No buyer, seller contact or order data is exposed. 600 requests an hour a key.
 */
final class PartnerApiService
{
    public const SCOPES = ['products', 'prices'];

    /** @return array{0:int,1:string} [id, plain key] */
    public static function createKey(string $name, array $scopes, int $adminId): array
    {
        $name = trim($name);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 80) throw new \DomainException('Name the partner (3 to 80 letters).');
        $scopes = array_values(array_intersect(self::SCOPES, $scopes));
        if (!$scopes) throw new \DomainException('Pick what the key may read.');
        $key = 'iqp_' . bin2hex(random_bytes(20));
        $id = (int)\DB::insert('INSERT INTO api_keys (name,key_hash,scopes,active,key_prefix,created_by) VALUES (?,?,?,1,?,?)',
            [$name, hash('sha256', $key), implode(',', $scopes), substr($key, 0, 8), $adminId]);
        if (function_exists('audit')) audit('api_key.create', 'api_key', (string)$id, null, ['name' => $name, 'scopes' => $scopes]);
        return [$id, $key];
    }

    public static function revoke(int $id, int $adminId): void
    {
        \DB::run('UPDATE api_keys SET active=0 WHERE id=?', [$id]);
        if (function_exists('audit')) audit('api_key.revoke', 'api_key', (string)$id, null, ['by' => $adminId]);
    }

    public static function auth(string $key): ?array
    {
        if (!preg_match('/^iqp_[a-f0-9]{40}$/', $key)) return null;
        $r = \DB::fetch('SELECT id, name, scopes FROM api_keys WHERE key_hash=? AND active=1', [hash('sha256', $key)]);
        if (!$r) return null;
        \DB::run('UPDATE api_keys SET last_used_at=NOW() WHERE id=?', [(int)$r['id']]);
        return ['id' => (int)$r['id'], 'name' => $r['name'], 'scopes' => array_values(array_filter(explode(',', (string)$r['scopes'])))];
    }

    public static function keys(): array
    {
        return \DB::fetchAll('SELECT id, name, key_prefix, scopes, active, last_used_at, created_at FROM api_keys ORDER BY active DESC, id DESC LIMIT 100');
    }

    public static function products(array $q): array
    {
        $limit = max(1, min(500, (int)($q['limit'] ?? 100))); $offset = max(0, (int)($q['offset'] ?? 0));
        $args = []; $where = "p.status='active'";
        if (!empty($q['category'])) { $where .= ' AND c.slug=?'; $args[] = (string)$q['category']; }
        if (!empty($q['updated_since']) && strtotime((string)$q['updated_since'])) { $where .= ' AND p.updated_at >= ?'; $args[] = date('Y-m-d H:i:s', strtotime((string)$q['updated_since'])); }
        $base = rtrim((string)(getenv('APP_URL') ?: 'https://iqpbox.com'), '/');
        $rows = \DB::fetchAll("SELECT p.id, p.slug, p.name, p.price, p.unit, p.stock, c.name AS category, p.updated_at
            FROM products p LEFT JOIN categories c ON c.id=p.category_id JOIN users u ON u.id=p.seller_id AND u.status='active'
            WHERE $where ORDER BY p.id LIMIT $limit OFFSET $offset", $args);
        return array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'price' => (float)$r['price'], 'currency' => 'NGN', 'unit' => $r['unit'],
            'stock' => (int)$r['stock'], 'category' => $r['category'], 'updated_at' => $r['updated_at'], 'url' => $base . '/product/' . rawurlencode((string)$r['slug'])], $rows);
    }

    public static function prices(): array
    {
        return array_map(fn($r) => ['product' => $r['name'], 'price' => (float)$r['market_price'], 'currency' => 'NGN', 'unit' => $r['unit'],
            'confidence' => $r['confidence'], 'basis' => $r['basis'], 'region' => $r['region'], 'source' => $r['source_title'], 'source_url' => $r['source_url'], 'source_date' => $r['source_date']],
            PriceRecordService::latest(false));
    }
}
