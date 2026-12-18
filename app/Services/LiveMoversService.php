<?php

namespace IqpBox\Services;

/**
 * v15.2 Farm World live movers: real IQP Riders and buyers on a self-pickup trip, placed in the 3D city from their phones'
 * GPS. Everyone in the city sees on-duty riders as anonymous "IQP Rider" okadas with what they are doing (free, going to a
 * pickup, carrying a delivery), with the position rounded to about 10 m. The buyer and seller of an order, and the rider
 * themselves, see that rider's first name and the order. A self-pickup buyer is shown only to that seller and to the buyer.
 * Only positions less than 10 minutes old are used; nothing here is stored.
 */
final class LiveMoversService
{
    private const FRESH_MINUTES = 10;
    private const RADIUS_KM = 30;

    public static function forCity(int $cityId, ?int $viewerId): array
    {
        $c = \DB::fetch('SELECT lat, lng FROM world_cities WHERE id=? AND active=1', [$cityId]);
        if (!$c || !dbTableExists('riders')) return ['riders' => [], 'pickups' => []];
        $lat0 = (float)$c['lat']; $lng0 = (float)$c['lng'];
        $dLat = self::RADIUS_KM / 111.32; $dLng = self::RADIUS_KM / (111.32 * max(0.2, cos(deg2rad($lat0))));
        $rows = \DB::fetchAll("SELECT r.user_id, r.lat, r.lng, r.vehicle, u.name,
                                      (SELECT j.id FROM rider_jobs j WHERE j.rider_id=r.user_id AND j.status IN ('accepted','picked_up') ORDER BY j.status='picked_up' DESC, j.id LIMIT 1) AS job_id
                               FROM riders r JOIN users u ON u.id=r.user_id
                               WHERE r.status='approved' AND r.online=1 AND r.lat IS NOT NULL AND r.loc_at > NOW() - INTERVAL " . self::FRESH_MINUTES . " MINUTE
                                 AND r.lat BETWEEN ? AND ? AND r.lng BETWEEN ? AND ? LIMIT 60", [$lat0 - $dLat, $lat0 + $dLat, $lng0 - $dLng, $lng0 + $dLng]);
        $riders = [];
        foreach ($rows as $r) {
            $job = $r['job_id'] ? \DB::fetch('SELECT j.status, j.seller_id, o.order_ref, o.buyer_id FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=?', [(int)$r['job_id']]) : null;
            $doing = !$job ? 'free' : ($job['status'] === 'picked_up' ? 'delivering' : 'to_pickup');
            $mine = $viewerId && ((int)$r['user_id'] === $viewerId || ($job && in_array($viewerId, [(int)$job['seller_id'], (int)$job['buyer_id']], true)));
            $row = ['key' => 'r' . substr(hash('sha256', 'rider:' . $r['user_id']), 0, 10), 'vehicle' => $r['vehicle'], 'doing' => $doing,
                'lat' => round((float)$r['lat'], 4), 'lng' => round((float)$r['lng'], 4), 'mine' => (bool)$mine];
            if ($mine) {
                $row['name'] = explode(' ', trim((string)$r['name']))[0];
                $row['lat'] = (float)$r['lat']; $row['lng'] = (float)$r['lng'];
                if ($job) $row['ref'] = $job['order_ref'];
                $row['you'] = (int)$r['user_id'] === $viewerId;
            }
            $riders[] = $row;
        }
        $pickups = [];
        if ($viewerId) foreach (SelfPickupService::liveFor($viewerId) as $p) {
            if (abs($p['lat'] - $lat0) > $dLat || abs($p['lng'] - $lng0) > $dLng) continue;
            $pickups[] = ['key' => 'p' . $p['id'], 'role' => $p['role'], 'buyer' => $p['buyer'], 'seller' => $p['seller'], 'ref' => $p['ref'],
                'lat' => $p['lat'], 'lng' => $p['lng'], 'pickup' => $p['pickup'], 'km_left' => $p['km_left']];
        }
        return ['riders' => $riders, 'pickups' => $pickups, 'origin' => ['lat' => $lat0, 'lng' => $lng0]];
    }
}
