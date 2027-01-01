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
 * v15.16: "business" adds topic top-products (best sellers and slow movers: product names, quantities and naira
 * totals), escrow (money held for buyers, the disputed part, and money released in the period), people (new
 * buyers and sellers in the period, active sellers, approved and online riders) and security (codes sent this hour and
 * whether sending is paused, failed sign-ins in the last day, failing health checks): whole numbers only. A separate "support" permission lists open disputes for the assistant's support agent to draft replies:
 * what was reported, the order and its items, and the two sides by role and first name only. Never emails, phones,
 * addresses, surnames or account details. Also never ticked by default.
 */
final class PartnerApiService
{
    public const SCOPES = ['products', 'prices', 'business', 'support'];
    public const BUSINESS_TOPICS = ['orders', 'rider-jobs', 'payouts', 'disputes', 'top-products', 'escrow', 'people', 'security'];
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
        $checked = array_map(fn($r) => ['product' => $r['name'], 'price' => (float)$r['market_price'], 'currency' => 'NGN', 'unit' => $r['unit'],
            'confidence' => $r['confidence'], 'basis' => $r['basis'], 'region' => $r['region'], 'source' => $r['source_title'], 'source_url' => $r['source_url'], 'source_date' => $r['source_date']],
            PriceRecordService::latest(false));
        // v15.27: then the daily World Bank / WFP prices (per kg, crate or litre) for crops with no checked price
        $have = array_map(fn($r) => mb_strtolower((string)$r['product']), $checked);
        foreach (\IqpBox\Services\MarketPriceFeed::officialRows() as $o) {
            if (in_array(mb_strtolower(trim((string)preg_replace('/\s*\((crate of \d+|per litre)\)/i', '', $o['crop']))), $have, true)) continue;
            $checked[] = ['product' => trim((string)preg_replace('/\s*\((crate of \d+|per litre)\)/i', '', $o['crop'])),   // the unit travels on its own
                 'price' => $o['price'], 'currency' => 'NGN', 'unit' => $o['per'], 'confidence' => 'quoted',
                'basis' => $o['basis'], 'region' => $o['region'], 'source' => $o['source'], 'source_url' => $o['url'], 'source_date' => $o['date']];
        }
        return $checked;
    }

    /**
     * Totals for the IQP assistant. $period: today (since midnight), week (the last 7 days including today) or month
     * (since the 1st). Uses the site's time zone (the DB session follows PHP's, see config/database.php).
     * @return array<string,int>
     */
    public static function business(string $topic, string $period = 'today'): array
    {
        if (!in_array($topic, self::BUSINESS_TOPICS, true)) throw new \DomainException('topic must be orders, rider-jobs, payouts, disputes, top-products, escrow, people or security.');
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
            case 'top-products':
                $top = \DB::fetchAll("SELECT COALESCE(p.name, oi.product_name) AS name, SUM(oi.qty) AS q, SUM(oi.subtotal) AS v
                    FROM order_items oi JOIN orders o ON o.id=oi.order_id LEFT JOIN products p ON p.id=oi.product_id
                    WHERE o.payment_status='paid' AND o.created_at >= ? GROUP BY COALESCE(p.name, oi.product_name) ORDER BY v DESC LIMIT 5", [$since]);
                $slow = \DB::fetchAll("SELECT p.name, p.stock, DATEDIFF(NOW(), p.created_at) AS days FROM products p
                    JOIN users u ON u.id=p.seller_id AND u.status='active'
                    WHERE p.status='active' AND p.stock > 0 AND p.created_at < ? AND NOT EXISTS (SELECT 1 FROM order_items oi
                        JOIN orders o ON o.id=oi.order_id WHERE oi.product_id=p.id AND o.payment_status='paid' AND o.created_at >= ?)
                    ORDER BY p.stock DESC, p.id LIMIT 5", [$since, $since]);
                return [
                    'top' => array_map(fn($r) => ['name' => (string)$r['name'], 'qty' => $int($r['q']), 'value_ngn' => $int($r['v'])], $top),
                    'slow' => array_map(fn($r) => ['name' => (string)$r['name'], 'stock' => $int($r['stock']), 'days_listed' => max(0, $int($r['days']))], $slow),
                ];
            case 'escrow':
                $h = \DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(amount_held),0) AS v FROM escrow_wallets
                    WHERE status IN ('holding','partial','partial_release','disputed') AND amount_held > 0");
                $d = \DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(amount_held),0) AS v FROM escrow_wallets WHERE status='disputed'");
                $r = \DB::fetch("SELECT COALESCE(SUM(amount_released),0) AS v FROM escrow_wallets
                    WHERE status IN ('released','partial','partial_release') AND COALESCE(updated_at, created_at) >= ?", [$since]);
                return ['held_ngn' => $int($h['v'] ?? 0), 'held_count' => $int($h['n'] ?? 0), 'disputed_ngn' => $int($d['v'] ?? 0),
                    'disputed_count' => $int($d['n'] ?? 0), 'released_ngn' => $int($r['v'] ?? 0)];
            case 'people':
                $sellers = "'farmer','wholesaler','seller'";
                $nb = \DB::fetch("SELECT COUNT(*) AS n FROM users WHERE role='buyer' AND created_at >= ?", [$since]);
                $ns = \DB::fetch("SELECT COUNT(*) AS n FROM users WHERE role IN ($sellers) AND created_at >= ?", [$since]);
                $as = \DB::fetch("SELECT COUNT(DISTINCT u.id) AS n FROM users u JOIN products p ON p.seller_id=u.id AND p.status='active'
                    WHERE u.role IN ($sellers) AND u.status='active'");
                $ra = \DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(online),0) AS o FROM riders WHERE status='approved'");
                return ['new_buyers' => $int($nb['n'] ?? 0), 'new_sellers' => $int($ns['n'] ?? 0), 'active_sellers' => $int($as['n'] ?? 0),
                    'riders_approved' => $int($ra['n'] ?? 0), 'riders_online' => $int($ra['o'] ?? 0)];
            case 'security':   // v15.22: counts only, for IQP HQ's Cyber Watch floor
                $win = time() - 86400;
                $f = \DB::fetch("SELECT COALESCE(SUM(hits),0) AS n, COUNT(DISTINCT key_hash) AS k FROM rate_limits WHERE bucket='login_fail_email' AND window_start >= ?", [$win]);
                $ip = \DB::fetch("SELECT COUNT(DISTINCT key_hash) AS k FROM rate_limits WHERE bucket='login_fail_ip' AND window_start >= ?", [$win]);
                $paused = \IqpBox\Security\OtpGuard::paused();
                $hc = [];
                try { $hc = \DB::fetchAll("SELECT check_key, status, updated_at FROM health_checks"); } catch (\Throwable $e) { /* before the health table exists */ }
                $failing = array_values(array_map(fn($r) => (string)$r['check_key'], array_filter($hc, fn($r) => $r['status'] === 'fail')));
                return [
                    'codes' => ['last_hour' => \IqpBox\Security\OtpGuard::lastHour(), 'cap' => \IqpBox\Security\OtpGuard::hourlyCap(),
                        'paused' => (bool)$paused, 'paused_since' => $paused ? (string)($paused['since'] ?? '') : null],
                    'sign_ins' => ['failed_24h' => $int($f['n'] ?? 0), 'accounts_tried' => $int($f['k'] ?? 0), 'addresses' => $int($ip['k'] ?? 0)],
                    'health' => ['fail' => count($failing), 'warn' => count(array_filter($hc, fn($r) => $r['status'] === 'warn')),
                        'failing' => array_slice($failing, 0, 5), 'checked_at' => $hc ? (string)max(array_column($hc, 'updated_at')) : null],
                ];
            default: // disputes
                $r = \DB::fetch("SELECT COUNT(*) AS n FROM disputes WHERE status IN ('open','in_review')");
                return ['pending' => $int($r['n'] ?? 0)];
        }
    }

    /**
     * v15.16 "support": open and in-review disputes, newest first, for the IQP assistant's support agent to draft
     * replies the owner approves. The two sides appear by role and first name only.
     * @return list<array<string,mixed>>
     */
    public static function openDisputes(int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $rows = \DB::fetchAll("SELECT d.id, d.category, d.subject, d.description, d.status, d.created_at, o.order_ref, o.total, o.buyer_id,
                d.opened_by, d.order_id, ob.name AS opener, ag.name AS against_name, d.against_user_id
            FROM disputes d JOIN orders o ON o.id=d.order_id JOIN users ob ON ob.id=d.opened_by JOIN users ag ON ag.id=d.against_user_id
            WHERE d.status IN ('open','in_review') ORDER BY d.created_at DESC, d.id DESC LIMIT $limit");
        $first = fn($name) => (string)(preg_split('/\s+/', trim((string)$name))[0] ?? '');
        $role = fn($uid, $buyer) => (int)$uid === (int)$buyer ? 'buyer' : 'seller';
        $out = [];
        foreach ($rows as $r) {
            $items = \DB::fetchAll('SELECT COALESCE(p.name, oi.product_name) AS name, oi.qty FROM order_items oi
                LEFT JOIN products p ON p.id=oi.product_id WHERE oi.order_id=? ORDER BY oi.id LIMIT 20', [(int)$r['order_id']]);
            $out[] = [
                'id' => (int)$r['id'], 'order_ref' => (string)$r['order_ref'], 'category' => (string)$r['category'],
                'subject' => (string)($r['subject'] ?? ''), 'description' => mb_substr((string)($r['description'] ?? ''), 0, 2000),
                'status' => (string)$r['status'], 'opened_at' => (string)$r['created_at'],
                'opened_by' => ['role' => $role($r['opened_by'], $r['buyer_id']), 'first_name' => $first($r['opener'])],
                'against' => ['role' => $role($r['against_user_id'], $r['buyer_id']), 'first_name' => $first($r['against_name'])],
                'order_total_ngn' => (int)round((float)$r['total']),
                'items' => array_map(fn($i) => ['name' => (string)$i['name'], 'qty' => (int)$i['qty']], $items),
            ];
        }
        return $out;
    }
}
