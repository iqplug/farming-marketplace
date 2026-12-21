<?php

namespace IqpBox\Services;

/**
 * Read-only partner API (v12 Later phase): api/v1/partner.php. Partners send X-API-Key with a key staff create in
 * Admin → Partners. The key is shown once; only its SHA-256 hash is kept (the existing api_keys table). Each key may
 * read "products" (live listings: name, price, unit, stock, category, page link) and/or "prices" (checked market prices
 * with source and date, never estimates). No buyer, seller contact or order data is exposed. 600 requests an hour a key.
 * v15.15: a key may also read "business": whole-number totals for the owner's IQP voice assistant (orders paid and their
 * value, rider jobs by status, payouts paid, open disputes). Counts and sums only: no names, contacts, refs or accounts.
 * Staff tick it only for the owner's own assistant key; it is never ticked by default.
 */
final class PartnerApiService
{
    public const SCOPES = ['products', 'prices', 'business'];
    public const BUSINESS_TOPICS = ['orders', 'rider-jobs', 'payouts', 'disputes'];
    public const PERIODS = ['today', 'week', 'month'];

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

    /**
     * Totals for the IQP assistant. $period: today (since midnight), week (the last 7 days including today) or month
     * (since the 1st). Uses the site's time zone (the DB session follows PHP's, see config/database.php).
     * @return array<string,int>
     */
    public static function business(string $topic, string $period = 'today'): array
    {
        if (!in_array($topic, self::BUSINESS_TOPICS, true)) throw new \DomainException('topic must be orders, rider-jobs, payouts or disputes.');
        if (!in_array($period, self::PERIODS, true)) throw new \DomainException('period must be today, week or month.');
        $since = match ($period) {
            'today' => date('Y-m-d 00:00:00'),
            'week' => date('Y-m-d 00:00:00', strtotime('-6 days')),
            'month' => date('Y-m-01 00:00:00'),
        };
        $int = fn($v) => (int)round((float)($v ?? 0));
        switch ($topic) {
            case 'orders':
                $r = \DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(total),0) AS v FROM orders WHERE payment_status='paid' AND created_at >= ?", [$since]);
                $p = \DB::fetch("SELECT COUNT(*) AS n FROM orders WHERE payment_status='paid' AND status NOT IN ('delivered','completed','cancelled','refunded')");
                return ['count' => $int($r['n'] ?? 0), 'value_ngn' => $int($r['v'] ?? 0), 'pending' => $int($p['n'] ?? 0)];
            case 'rider-jobs':
                $rows = \DB::fetchAll("SELECT status, COUNT(*) AS n FROM rider_jobs WHERE status IN ('open','accepted','picked_up') GROUP BY status");
                $by = array_column($rows, 'n', 'status');
                $d = \DB::fetch("SELECT COUNT(*) AS n FROM rider_jobs WHERE status='delivered' AND delivered_at >= ?", [date('Y-m-d 00:00:00')]);
                return ['open' => $int($by['open'] ?? 0), 'accepted' => $int($by['accepted'] ?? 0), 'picked_up' => $int($by['picked_up'] ?? 0),
                    'delivered_today' => $int($d['n'] ?? 0)];
            case 'payouts':
                $r = \DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS v FROM seller_payouts WHERE status='paid' AND processed_at >= ?", [$since]);
                return ['count' => $int($r['n'] ?? 0), 'total_ngn' => $int($r['v'] ?? 0)];
            default: // disputes
                $r = \DB::fetch("SELECT COUNT(*) AS n FROM disputes WHERE status IN ('open','in_review')");
                return ['pending' => $int($r['n'] ?? 0)];
        }
    }
}
