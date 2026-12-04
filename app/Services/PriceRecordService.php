<?php

namespace IqpBox\Services;

/**
 * Researched Nigerian market prices (v12 Next phase). A price file (database/prices/*.json) gives each product's
 * price per catalogue unit, how it was reached and its source. apply() sets product prices by slug and keeps every
 * change in price_records, so the shop can show where a price came from and staff can see which still need checking.
 */
final class PriceRecordService
{
    public const CONFIDENCE = ['quoted', 'derived', 'listing', 'estimate', 'checked'];

    /**
     * @param array $file  decoded price file: {sources:{key:{title,url,date}}, prices:[{slug,unit,price,confidence,source,basis}]}
     * @param array $opt   dry_run (bool), activate (bool: pending products with a sourced price and a photo go live),
     *                     markup (percent added to the product price; the record keeps the market price), by (admin id)
     * @return array{changed:int, unchanged:int, activated:int, skipped:list<string>, not_found:list<string>, rows:list<array>}
     */
    public static function apply(array $file, array $opt = []): array
    {
        $sources = is_array($file['sources'] ?? null) ? $file['sources'] : [];
        $rows = self::validate($file['prices'] ?? null, $sources);
        $dry = !empty($opt['dry_run']); $activate = !empty($opt['activate']);
        $markup = (float)($opt['markup'] ?? 0);
        if ($markup < 0 || $markup > 200) throw new \InvalidArgumentException('Markup must be between 0 and 200 percent.');
        $by = isset($opt['by']) ? (int)$opt['by'] : null;

        $out = ['changed' => 0, 'unchanged' => 0, 'activated' => 0, 'skipped' => [], 'not_found' => [], 'rows' => []];
        foreach ($rows as $r) {
            $p = \DB::fetch('SELECT id, price, status, image_path FROM products WHERE slug = ?', [$r['slug']]);
            if (!$p) { $out['not_found'][] = $r['slug']; continue; }
            if (in_array($p['status'], ['rejected', 'inactive'], true)) { $out['skipped'][] = $r['slug']; continue; }
            $src = $r['source'] !== null ? $sources[$r['source']] : null;
            $new = round($r['price'] * (1 + $markup / 100));
            $goLive = $activate && $p['status'] === 'pending' && $r['confidence'] !== 'estimate' && trim((string)$p['image_path']) !== '' && $new > 0;
            $same = abs((float)$p['price'] - $new) < 0.005;
            $last = \DB::fetch('SELECT price, source_url, confidence FROM price_records WHERE product_id = ? ORDER BY id DESC LIMIT 1', [$p['id']]);
            $recordSame = $last && abs((float)$last['price'] - $r['price']) < 0.005 && (string)$last['source_url'] === (string)($src['url'] ?? '') && $last['confidence'] === $r['confidence'];
            $out['rows'][] = ['slug' => $r['slug'], 'old' => (float)$p['price'], 'new' => $new, 'confidence' => $r['confidence'], 'go_live' => $goLive];
            if ($same && $recordSame && !$goLive) { $out['unchanged']++; continue; }
            $out['changed']++;
            if ($goLive) $out['activated']++;
            if ($dry) continue;
            \DB::run('UPDATE products SET price = ?' . ($goLive ? ", status = 'active'" : '') . ' WHERE id = ?', [$new, $p['id']]);
            if (!$recordSame) {
                \DB::insert('INSERT INTO price_records (product_id, slug, unit, price, confidence, basis, source_title, source_url, source_date, region, recorded_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [
                    $p['id'], $r['slug'], $r['unit'], $r['price'], $r['confidence'], mb_substr($r['basis'], 0, 500),
                    $src ? mb_substr((string)$src['title'], 0, 255) : null, $src ? mb_substr((string)$src['url'], 0, 500) : null,
                    $src && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($src['date'] ?? '')) ? $src['date'] : null, $r['region'], $by,
                ]);
            }
        }
        return $out;
    }

    /** Staff record a price they checked themselves (market visit, supplier quote). Does not change the shop price. */
    public static function recordCheck(int $productId, float $price, string $basis, ?string $region, int $adminId, ?string $url = null): int
    {
        $p = \DB::fetch('SELECT id, slug, unit FROM products WHERE id = ?', [$productId]);
        if (!$p) throw new \InvalidArgumentException('Product not found.');
        if ($price <= 0 || $price > 100000000) throw new \InvalidArgumentException('Enter a price above ₦0.');
        $basis = trim($basis);
        if (mb_strlen($basis) < 5) throw new \InvalidArgumentException('Say where the price came from (market, seller, date).');
        if ($url !== null && $url !== '' && !preg_match('#^https://#i', $url)) throw new \InvalidArgumentException('A source link must start with https://');
        return (int)\DB::insert('INSERT INTO price_records (product_id, slug, unit, price, confidence, basis, source_url, source_date, region, recorded_by) VALUES (?,?,?,?,?,?,?,CURDATE(),?,?)',
            [$p['id'], $p['slug'], $p['unit'], round($price, 2), 'checked', mb_substr($basis, 0, 500), $url ?: null, $region ? mb_substr(trim($region), 0, 80) : null, $adminId]);
    }

    /** Latest record per product for the public price page and product pages. Estimates are left out unless asked. */
    public static function latest(bool $withEstimates = false, ?int $productId = null): array
    {
        $sql = "SELECT pr.product_id, pr.price AS market_price, pr.unit, pr.confidence, pr.basis, pr.source_title, pr.source_url, pr.source_date, pr.region, pr.created_at,
                       p.name, p.slug, p.price AS shop_price, p.status, c.name AS category
                FROM price_records pr
                JOIN (SELECT product_id, MAX(id) id FROM price_records WHERE product_id IS NOT NULL GROUP BY product_id) m ON m.id = pr.id
                JOIN products p ON p.id = pr.product_id
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE 1=1" . ($withEstimates ? '' : " AND pr.confidence <> 'estimate'") . ($productId ? ' AND pr.product_id = ' . (int)$productId : '') . '
                ORDER BY c.name, p.name';
        return \DB::fetchAll($sql);
    }

    public static function history(int $productId, int $limit = 12): array
    {
        return \DB::fetchAll('SELECT price, unit, confidence, basis, source_title, source_url, source_date, region, created_at FROM price_records WHERE product_id = ? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)), [$productId]);
    }

    private static function validate(mixed $prices, array $sources): array
    {
        if (!is_array($prices) || !$prices) throw new \InvalidArgumentException('The price file has no prices.');
        $out = [];
        foreach ($prices as $i => $r) {
            $slug = (string)($r['slug'] ?? ''); $price = $r['price'] ?? null; $conf = (string)($r['confidence'] ?? '');
            if (!preg_match('/^[a-z0-9-]{2,190}$/', $slug)) throw new \InvalidArgumentException("Row $i: bad slug.");
            if (!is_numeric($price) || (float)$price <= 0) throw new \InvalidArgumentException("Row $i ($slug): price must be above 0.");
            if (!in_array($conf, self::CONFIDENCE, true)) throw new \InvalidArgumentException("Row $i ($slug): unknown confidence \"$conf\".");
            $src = $r['source'] ?? null;
            if ($src !== null && !isset($sources[$src])) throw new \InvalidArgumentException("Row $i ($slug): source \"$src\" is not listed.");
            if ($src === null && $conf !== 'estimate') throw new \InvalidArgumentException("Row $i ($slug): only an estimate may have no source.");
            $out[] = ['slug' => $slug, 'price' => (float)$price, 'confidence' => $conf, 'source' => $src, 'unit' => (string)($r['unit'] ?? 'kg'),
                      'basis' => (string)($r['basis'] ?? ''), 'region' => isset($r['region']) ? (string)$r['region'] : null];
        }
        return $out;
    }
}
