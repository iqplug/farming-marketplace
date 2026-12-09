<?php
declare(strict_types=1);
namespace IqpBox\Services;

/**
 * v14: real market names for a Farm World city from OpenStreetMap (amenity=marketplace with a name, within 15 km of the
 * city centre), through the public Overpass API. New markets are added as "Name to be confirmed" (verified = 0) with the
 * OpenStreetMap object as their source, so staff check each one before it shows as confirmed. Nothing is invented: a city
 * with no mapped markets simply gets none. Data © OpenStreetMap contributors, ODbL.
 */
final class MarketImportService
{
    /** Tests replace this with function (string $url, string $body): ?string. */
    public static $http = null;
    public const RADIUS_M = 15000;

    private static function post(string $url, string $body): ?string
    {
        if (self::$http) return (self::$http)($url, $body);
        if (!function_exists('curl_init')) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['data' => $body]), CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'IQP-Farms-FarmWorld/1.0 (+https://iqpbox.com)']);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code === 200 ? (string)$res : null;
    }

    /** @return array{added:int, skipped:int, found:int} */
    public static function fromOsm(int $cityId): array
    {
        $c = \DB::fetch('SELECT id, slug, name, lat, lng FROM world_cities WHERE id=?', [$cityId]);
        if (!$c || $c['lat'] === null) throw new \DomainException('That city has no map position.');
        $q = '[out:json][timeout:30];(node["amenity"="marketplace"]["name"](around:' . self::RADIUS_M . ',' . $c['lat'] . ',' . $c['lng'] . ');'
           . 'way["amenity"="marketplace"]["name"](around:' . self::RADIUS_M . ',' . $c['lat'] . ',' . $c['lng'] . '););out center 200;';
        $body = self::post('https://overpass-api.de/api/interpreter', $q);
        $j = $body ? json_decode($body, true) : null;
        if (!is_array($j) || !isset($j['elements'])) throw new \RuntimeException('OpenStreetMap did not answer. Try again in a few minutes.');
        $have = \DB::fetchAll('SELECT name, osm_id, source FROM world_markets WHERE city_id=?', [$cityId]);
        $names = array_map(fn($r) => mb_strtolower(trim($r['name'])), $have);
        $osm = array_map(fn($r) => $r['source'] . ':' . $r['osm_id'], array_filter($have, fn($r) => $r['osm_id'] !== null));
        $room = max(0, WorldService::MAX_MARKETS - count($have));
        $added = 0; $skipped = 0;
        foreach ($j['elements'] as $e) {
            $name = trim(mb_substr((string)($e['tags']['name'] ?? ''), 0, 120)); $type = (string)($e['type'] ?? '');
            if ($name === '' || !in_array($type, ['node', 'way'], true) || !isset($e['id'])) { $skipped++; continue; }
            $src = 'osm_' . $type; $lat = $e['lat'] ?? ($e['center']['lat'] ?? null); $lng = $e['lon'] ?? ($e['center']['lon'] ?? null);
            if (in_array(mb_strtolower($name), $names, true) || in_array($src . ':' . $e['id'], $osm, true) || $added >= $room) { $skipped++; continue; }
            $slug = mb_substr($c['slug'] . '-' . trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: 'market')), '-'), 0, 70) . '-' . substr((string)$e['id'], -6);
            \DB::run("INSERT INTO world_markets (city_id, slug, name, kind, market_days, blurb, slots, active, verified, source, osm_id, lat, lng)
                      VALUES (?,?,?,'open_market','',NULL,12,1,0,?,?,?,?)", [$cityId, $slug, $name, $src, (int)$e['id'], $lat, $lng]);
            $names[] = mb_strtolower($name); $added++;
        }
        return ['added' => $added, 'skipped' => $skipped, 'found' => count($j['elements'])];
    }

    /** Link to the OpenStreetMap object a market came from, or null. */
    public static function osmUrl(?string $source, $osmId): ?string
    {
        if ($osmId === null || !in_array($source, ['osm_node', 'osm_way'], true)) return null;
        return 'https://www.openstreetmap.org/' . substr((string)$source, 4) . '/' . (int)$osmId;
    }
}
