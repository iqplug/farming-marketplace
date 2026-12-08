<?php
declare(strict_types=1);
namespace IqpBox\Services;

/** Price alerts: a buyer asks to be told when a live product's price falls to their target. Checked by cron. */
final class PriceAlertService
{
    /** Tell each owner whose target has been reached, once, then close that alert. Returns how many were sent. */
    public static function runDue(): int
    {
        if (!dbTableExists('price_alerts')) return 0;
        $rows = \DB::fetchAll("SELECT pa.id, pa.user_id, pa.target_price, p.id AS pid, p.name, p.slug, p.price, p.unit
            FROM price_alerts pa JOIN products p ON p.id = pa.product_id
            WHERE pa.active = 1 AND p.status = 'active' AND p.price > 0 AND p.price <= pa.target_price LIMIT 500");
        $n = 0;
        foreach ($rows as $r) {
            if (\DB::run('UPDATE price_alerts SET active = 0 WHERE id = ? AND active = 1', [$r['id']]) !== 1) continue;
            createNotification((int)$r['user_id'], 'alert', 'Price alert: ' . $r['name'],
                $r['name'] . ' is now ₦' . number_format((float)$r['price']) . '/' . $r['unit'] . ', at or below your target of ₦' . number_format((float)$r['target_price']) . '.',
                '/product/' . $r['slug']);
            $n++;
        }
        return $n;
    }
}
