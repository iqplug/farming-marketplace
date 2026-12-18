<?php

namespace IqpBox\Services;

/**
 * v15.5 Farm World: live detail from OpenStreetMap for a city that has a street tile (world/tiles/<slug>.json).
 * The tile has roads and plain outlines; this adds, for every building, what mappers recorded about it: its type
 * (house, apartments, church, mosque, shop…), storeys, height, roof shape and colours, and its name; plus named
 * places (shops, banks, schools…) and mapped trees. Fetched from the Overpass API on the server (never from visitors'
 * browsers), saved as world/tiles/live/<slug>.json (a static file the CDN can cache) and refreshed every 30 days by
 * cron/daily.php, so new OpenStreetMap edits reach Farm World. Data © OpenStreetMap contributors, ODbL.
 */
final class OsmDetailService
{
    public const MAX_AGE = 30 * 86400;
    private const RETRY_AFTER = 3600;   // after a failed fetch, wait an hour before asking Overpass again
    /** Tests replace this with a function (string $query): ?string returning the Overpass JSON; null = the real network. */
    public static $http = null;
    /** Tests point this at a scratch folder. */
    public static ?string $root = null;

    private static function root(): string { return self::$root ?? dirname(__DIR__, 2); }
    public static function file(string $slug): string { return self::root() . '/world/tiles/live/' . $slug . '.json'; }
    private static function validSlug(string $s): bool { return (bool)preg_match('/^[a-z0-9-]{1,64}$/', $s); }

    /** Status of a city's detail file; fetches it first when it is missing (one fetch at a time per city). */
    public static function ensure(string $slug, bool $fetchIfMissing = true): array
    {
        if (!self::validSlug($slug)) throw new \InvalidArgumentException('Unknown city.');
        $f = self::file($slug);
        if (!is_file($f) && $fetchIfMissing) self::refresh($slug);
        if (!is_file($f)) return ['ready' => false];
        clearstatcache(true, $f);
        return ['ready' => true, 'url' => 'world/tiles/live/' . $slug . '.json?v=' . filemtime($f), 'at' => gmdate('c', filemtime($f))];
    }

    /** Fetches and saves the detail for one city. Returns true when a fresh file was written. */
    public static function refresh(string $slug): bool
    {
        if (!self::validSlug($slug)) return false;
        $tilePath = self::root() . '/world/tiles/' . $slug . '.json';
        if (!is_file($tilePath)) return false;
        $dir = dirname(self::file($slug)); if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
        $fail = $dir . '/' . $slug . '.fail';
        if (is_file($fail) && filemtime($fail) > time() - self::RETRY_AFTER) return false;
        $lock = fopen($dir . '/' . $slug . '.lock', 'c'); if (!$lock) return false;
        if (!flock($lock, LOCK_EX | LOCK_NB)) { fclose($lock); return false; }   // someone else is fetching it right now
        try {
            $tile = json_decode((string)file_get_contents($tilePath), true);
            $o = $tile['origin'] ?? null; $r = (int)($tile['radius'] ?? 2000);
            if (!is_array($o) || count($o) < 2) return false;
            $q = self::query((float)$o[0], (float)$o[1], max(300, min(3000, $r)));
            $body = self::$http ? (self::$http)($q) : self::post($q);
            $j = $body ? json_decode($body, true) : null;
            if (!is_array($j) || !isset($j['elements'])) { touch($fail); return false; }
            $out = self::convert($j['elements'], (float)$o[0], (float)$o[1]);
            if (!$out['buildings']) { touch($fail); return false; }
            $tmp = self::file($slug) . '.tmp';
            if (file_put_contents($tmp, json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return false;
            rename($tmp, self::file($slug)); @unlink($fail);
            return true;
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    /** Cities whose detail is missing or older than 30 days, oldest first (for the daily cron). */
    public static function stale(int $limit = 3): array
    {
        $ix = json_decode((string)@file_get_contents(self::root() . '/world/tiles/index.json'), true);
        $slugs = is_array($ix) ? ($ix['tiles'] ?? $ix) : [];
        clearstatcache();
        $rows = [];
        foreach ($slugs as $s) {
            if (!is_string($s) || !self::validSlug($s)) continue;
            $f = self::file($s); $t = is_file($f) ? filemtime($f) : 0;
            if ($t < time() - self::MAX_AGE) $rows[] = [$t, $s];
        }
        sort($rows);
        return array_slice(array_column($rows, 1), 0, $limit);
    }

    public static function query(float $lat, float $lng, int $r): string
    {
        $a = "(around:$r,$lat,$lng)";
        return "[out:json][timeout:90];way[\"building\"]$a;out tags geom;"
            . "node[\"natural\"=\"tree\"]$a;out skel;"
            . "(node[\"name\"][\"amenity\"]$a;node[\"name\"][\"shop\"]$a;node[\"name\"][\"office\"]$a;node[\"name\"][\"tourism\"]$a;node[\"name\"][\"leisure\"]$a;);out;";
    }

    private static function post(string $q): ?string
    {
        if (getenv('OSM_DISABLED') === '1' || !function_exists('curl_init')) return null;
        $url = getenv('OVERPASS_URL') ?: 'https://overpass-api.de/api/interpreter';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query(['data' => $q]),
            CURLOPT_TIMEOUT => 100, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_USERAGENT => 'IQP-FarmWorld/1.5 (+https://iqpbox.com)', CURLOPT_ENCODING => '']);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code === 200 && is_string($res) ? $res : null;
    }

    private static function num($v): ?float
    {
        if ($v === null || $v === '') return null;
        if (!preg_match('/^\s*(\d+(?:[.,]\d+)?)/', (string)$v, $m)) return null;
        return (float)str_replace(',', '.', $m[1]);
    }

    private static function colour($v): ?string
    {
        $v = strtolower(trim((string)$v)); if ($v === '') return null;
        if (preg_match('/^#?([0-9a-f]{6}|[0-9a-f]{3})$/', $v, $m)) return '#' . $m[1];
        return preg_match('/^[a-z]{3,20}$/', $v) ? $v : null;   // a CSS colour name; the page checks it
    }

    /** Overpass elements → compact detail in the same metres as the tile (x east, z south of the tile origin). */
    public static function convert(array $els, float $lat0, float $lng0): array
    {
        $k = 111320.0; $c = cos(deg2rad($lat0));
        $P = fn($lat, $lng) => [round(($lng - $lng0) * $k * $c, 1), round(($lat0 - $lat) * $k, 1)];
        $out = ['source' => '© OpenStreetMap contributors, ODbL', 'origin' => [$lat0, $lng0], 'at' => gmdate('c'), 'buildings' => [], 'places' => [], 'trees' => []];
        foreach ($els as $e) {
            $t = $e['tags'] ?? [];
            if (($e['type'] ?? '') === 'way' && isset($t['building'])) {
                $g = $e['geometry'] ?? []; if (count($g) < 4) continue;
                $pts = []; foreach ($g as $p) $pts[] = $P((float)$p['lat'], (float)$p['lon']);
                array_pop($pts);   // closed ring: the last point repeats the first
                $b = ['p' => $pts, 't' => substr((string)$t['building'], 0, 24)];
                if (($t['amenity'] ?? '') === 'place_of_worship') $b['t'] = ($t['religion'] ?? '') === 'muslim' ? 'mosque' : (($t['religion'] ?? '') === 'christian' ? 'church' : $b['t']);
                $lv = self::num($t['building:levels'] ?? null); if ($lv !== null) $b['l'] = (int)max(1, min(60, round($lv)));
                $h = self::num($t['height'] ?? null); if ($h !== null && $h > 1 && $h < 400) $b['h'] = $h;
                $mh = self::num($t['min_height'] ?? null); if ($mh !== null && $mh > 0 && $mh < 300) $b['mh'] = $mh;
                if (!empty($t['roof:shape'])) $b['r'] = substr((string)$t['roof:shape'], 0, 16);
                if ($x = self::colour($t['roof:colour'] ?? null)) $b['rc'] = $x;
                if ($x = self::colour($t['building:colour'] ?? null)) $b['c'] = $x;
                if (!empty($t['roof:material'])) $b['rm'] = substr((string)$t['roof:material'], 0, 16);
                $name = trim((string)($t['name'] ?? '')); if ($name !== '') $b['n'] = mb_substr($name, 0, 48);
                foreach (['amenity', 'shop', 'office'] as $kk) if (!empty($t[$kk])) { $b['u'] = substr($kk . ':' . $t[$kk], 0, 32); break; }
                $out['buildings'][] = $b;
            } elseif (($e['type'] ?? '') === 'node' && isset($e['lat'])) {
                [$x, $z] = $P((float)$e['lat'], (float)$e['lon']);
                if (($t['natural'] ?? '') === 'tree' || !$t) { if (count($out['trees']) < 6000) $out['trees'][] = [$x, $z]; continue; }
                $name = trim((string)($t['name'] ?? '')); if ($name === '' || count($out['places']) >= 2500) continue;
                $kind = ''; foreach (['amenity', 'shop', 'office', 'tourism', 'leisure'] as $kk) if (!empty($t[$kk])) { $kind = $kk . ':' . $t[$kk]; break; }
                $out['places'][] = ['x' => $x, 'z' => $z, 'k' => substr($kind, 0, 32), 'n' => mb_substr($name, 0, 48)];
            }
        }
        return $out;
    }
}
