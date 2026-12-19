<?php

namespace IqpBox\Services;

/**
 * v15.6 address search for the delivery-place and pickup-point maps. Asks OpenStreetMap's Nominatim from the server
 * (never from visitors' browsers), within Nigeria by default (app setting geocode_countries, e.g. "ng" or "ng,gh"),
 * caches each answer for 30 days and keeps to Nominatim's one-request-a-second rule. Data © OpenStreetMap contributors.
 */
final class GeocodeService
{
    private const TTL = 30 * 86400;
    /** Tests replace this with function (string $url): ?string returning Nominatim's JSON. */
    public static $http = null;
    public static ?string $cacheDir = null;

    private static function dir(): string { return self::$cacheDir ?? dirname(__DIR__, 2) . '/storage/cache/geocode'; }

    public static function countries(): string
    {
        $v = function_exists('appSetting') ? (string)appSetting('geocode_countries', 'ng') : 'ng';
        $v = strtolower(preg_replace('/[^a-zA-Z,]/', '', $v));
        return $v !== '' ? $v : 'ng';
    }

    /** @return list<array{name:string,lat:float,lng:float}> */
    public static function search(string $q): array
    {
        $q = trim(preg_replace('/\s+/', ' ', strip_tags($q)));
        if (mb_strlen($q) < 3) throw new \DomainException('Type at least 3 letters of the address or place.');
        $q = mb_substr($q, 0, 120);
        $cc = self::countries(); $dir = self::dir();
        $file = $dir . '/' . sha1($cc . '|' . mb_strtolower($q)) . '.json';
        if (is_file($file) && filemtime($file) > time() - self::TTL) { $j = json_decode((string)file_get_contents($file), true); if (is_array($j)) return $j; }
        $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query(['q' => $q, 'format' => 'jsonv2', 'limit' => 6, 'countrycodes' => $cc, 'addressdetails' => 0]);
        $body = self::$http ? (self::$http)($url) : self::get($url, $dir);
        $rows = $body ? json_decode($body, true) : null;
        if (!is_array($rows)) throw new \RuntimeException('Address search is not answering right now. Tap the map instead.');
        $out = [];
        foreach ($rows as $r) {
            if (!isset($r['lat'], $r['lon'])) continue;
            $out[] = ['name' => mb_substr((string)($r['display_name'] ?? ''), 0, 160), 'lat' => round((float)$r['lat'], 6), 'lng' => round((float)$r['lon'], 6)];
        }
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        @file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
        return $out;
    }

    private static function get(string $url, string $dir): ?string
    {
        if (getenv('GEOCODE_DISABLED') === '1' || !function_exists('curl_init')) return null;
        // one request a second across the whole site (Nominatim's usage policy)
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $lk = @fopen($dir . '/.throttle', 'c+');
        if ($lk && flock($lk, LOCK_EX)) {
            $last = (float)stream_get_contents($lk); $wait = $last + 1.05 - microtime(true);
            if ($wait > 0) usleep((int)min(3e6, $wait * 1e6));
            ftruncate($lk, 0); rewind($lk); fwrite($lk, (string)microtime(true)); fflush($lk);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'IQP-Farms/1.6 (+https://iqpbox.com; admin@iqpbox.com)', CURLOPT_HTTPHEADER => ['Accept-Language: en']]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($lk) { flock($lk, LOCK_UN); fclose($lk); }
        return $code === 200 && is_string($res) ? $res : null;
    }
}
