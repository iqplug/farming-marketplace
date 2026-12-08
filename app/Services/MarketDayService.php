<?php

namespace IqpBox\Services;

/**
 * Market days in Farm World (v12 Next phase). Staff schedule an event at one of the world's markets; sellers join with
 * an offer; while it runs (and for the week before) visitors in that city see a banner with the sellers taking part
 * and can walk to the market. Sellers who have a stall in that market are told when one is scheduled.
 */
final class MarketDayService
{
    public static function schedule(int $adminId, int $marketId, string $title, string $starts, string $ends, string $description = ''): int
    {
        $m = \DB::fetch('SELECT id, name FROM world_markets WHERE id=? AND active=1', [$marketId]);
        if (!$m) throw new \DomainException('Choose a market.');
        $title = trim($title);
        if (mb_strlen($title) < 4 || mb_strlen($title) > 120) throw new \DomainException('Give the market day a title (4 to 120 characters).');
        $s = strtotime($starts); $e = strtotime($ends);
        if (!$s || !$e) throw new \DomainException('Enter a start and an end time.');
        if ($e <= $s) throw new \DomainException('The end must be after the start.');
        if ($e - $s > 3 * 86400) throw new \DomainException('A market day can last at most 3 days.');
        if ($e < time()) throw new \DomainException('That time has already passed.');
        $id = (int)\DB::insert('INSERT INTO market_days (title, market_id, starts_at, ends_at, description, created_by) VALUES (?,?,?,?,?,?)',
            [$title, $marketId, date('Y-m-d H:i:s', $s), date('Y-m-d H:i:s', $e), mb_substr(trim($description), 0, 500) ?: null, $adminId]);
        if (function_exists('createNotification')) {
            foreach (\DB::fetchAll('SELECT DISTINCT seller_id FROM world_stalls WHERE market_id=?', [$marketId]) as $r) {
                createNotification((int)$r['seller_id'], 'market_day', 'Market day: ' . $title, $m['name'] . ', ' . date('j M, g:ia', $s) . '. Join it from your dashboard to be listed with an offer.', '/dashboard#marketdays');
            }
        }
        if (function_exists('audit')) audit('market_day.schedule', 'market_day', $id, null, ['market' => $m['name'], 'starts' => date('c', $s)]);
        return $id;
    }

    public static function cancel(int $id): void
    {
        if (\DB::run("UPDATE market_days SET status='cancelled' WHERE id=? AND status='scheduled'", [$id]) !== 1) throw new \DomainException('Market day not found.');
    }

    public static function join(int $sellerId, int $dayId, string $offer): void
    {
        $d = \DB::fetch("SELECT id FROM market_days WHERE id=? AND status='scheduled' AND ends_at > NOW()", [$dayId]);
        if (!$d) throw new \DomainException('This market day is over or was cancelled.');
        $offer = trim($offer);
        if (mb_strlen($offer) > 160) throw new \DomainException('Keep the offer under 160 characters.');
        \DB::run('INSERT INTO market_day_sellers (market_day_id, seller_id, offer) VALUES (?,?,?) ON DUPLICATE KEY UPDATE offer=VALUES(offer)', [$dayId, $sellerId, $offer ?: null]);
    }

    public static function leave(int $sellerId, int $dayId): void
    {
        \DB::run('DELETE FROM market_day_sellers WHERE market_day_id=? AND seller_id=?', [$dayId, $sellerId]);
    }

    /** Running now or starting within 7 days, for one city (shown in Farm World). */
    public static function forCity(int $cityId): array
    {
        $days = \DB::fetchAll("SELECT d.id, d.title, d.market_id, m.name AS market, d.starts_at, d.ends_at, d.description, (d.starts_at <= NOW()) AS live
                               FROM market_days d JOIN world_markets m ON m.id=d.market_id
                               WHERE m.city_id=? AND d.status='scheduled' AND d.ends_at > NOW() AND d.starts_at < NOW() + INTERVAL 7 DAY
                               ORDER BY d.starts_at LIMIT 5", [$cityId]);
        foreach ($days as &$d) {
            $d['live'] = (bool)$d['live'];
            $d['sellers'] = \DB::fetchAll('SELECT u.name, s.offer, (SELECT st.id FROM world_stalls st WHERE st.seller_id=s.seller_id AND st.market_id=? LIMIT 1) AS stall_id
                                           FROM market_day_sellers s JOIN users u ON u.id=s.seller_id AND u.status="active" WHERE s.market_day_id=? ORDER BY s.joined_at LIMIT 30', [$d['market_id'], $d['id']]);
        }
        return $days;
    }

    /** Upcoming and running market days for the seller dashboard, with whether this seller joined. */
    public static function forSeller(int $sellerId): array
    {
        return \DB::fetchAll("SELECT d.id, d.title, m.name AS market, c.name AS city, d.starts_at, d.ends_at, d.description,
                                     s.offer, (s.seller_id IS NOT NULL) AS joined,
                                     (SELECT COUNT(*) FROM world_stalls st WHERE st.seller_id=? AND st.market_id=d.market_id) AS has_stall
                              FROM market_days d JOIN world_markets m ON m.id=d.market_id JOIN world_cities c ON c.id=m.city_id
                              LEFT JOIN market_day_sellers s ON s.market_day_id=d.id AND s.seller_id=?
                              WHERE d.status='scheduled' AND d.ends_at > NOW() ORDER BY d.starts_at LIMIT 30", [$sellerId, $sellerId]);
    }

    public static function all(): array
    {
        return \DB::fetchAll('SELECT d.*, m.name AS market, c.name AS city, (SELECT COUNT(*) FROM market_day_sellers s WHERE s.market_day_id=d.id) AS sellers
                              FROM market_days d JOIN world_markets m ON m.id=d.market_id JOIN world_cities c ON c.id=m.city_id ORDER BY d.starts_at DESC LIMIT 60');
    }
}
