<?php

namespace IqpBox\Services;

/**
 * Real weather for each city from Open-Meteo (free, no key, CC BY 4.0, https://open-meteo.com). Cached 30 minutes per
 * city in world_weather, so a busy city makes at most 48 calls a day. If the call fails the world simply shows clear sky.
 */
final class WeatherService
{
    public static function forCity(int $cityId): ?array
    {
        $c = \DB::fetch('SELECT id,lat,lng FROM world_cities WHERE id=?', [$cityId]); if (!$c) return null;
        $row = \DB::fetch('SELECT data, fetched_at FROM world_weather WHERE city_id=?', [$cityId]);
        if ($row && strtotime($row['fetched_at']) > time() - 1800) return json_decode($row['data'], true);
        if (getenv('WEATHER_DISABLED') === '1' || !function_exists('curl_init')) return $row ? json_decode($row['data'], true) : null;
        $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . $c['lat'] . '&longitude=' . $c['lng'] . '&current=temperature_2m,relative_humidity_2m,precipitation,rain,cloud_cover,wind_speed_10m,weather_code&timezone=auto';
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = $code === 200 ? json_decode((string)$res, true) : null; $cur = $j['current'] ?? null;
        if (!$cur) { if ($row) \DB::run('UPDATE world_weather SET fetched_at=NOW() WHERE city_id=?', [$cityId]); return $row ? json_decode($row['data'], true) : null; }
        $code = (int)($cur['weather_code'] ?? 0);
        $w = ['temp_c' => $cur['temperature_2m'] ?? null, 'humidity' => $cur['relative_humidity_2m'] ?? null, 'rain_mm' => (float)($cur['rain'] ?? $cur['precipitation'] ?? 0), 'cloud' => (int)($cur['cloud_cover'] ?? 0),
              'wind_kmh' => $cur['wind_speed_10m'] ?? null, 'code' => $code, 'kind' => self::kind($code), 'source' => 'Open-Meteo', 'at' => gmdate('c')];
        \DB::run('INSERT INTO world_weather (city_id,data,fetched_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE data=VALUES(data), fetched_at=NOW()', [$cityId, json_encode($w)]);
        return $w;
    }
    /** WMO weather code to a simple kind the 3D sky understands. */
    public static function kind(int $c): string
    {
        if (in_array($c, [95, 96, 99], true)) return 'storm';
        if (($c >= 51 && $c <= 67) || ($c >= 80 && $c <= 82)) return 'rain';
        if ($c === 45 || $c === 48) return 'haze';
        if ($c === 3) return 'overcast';
        if ($c === 1 || $c === 2) return 'partly';
        return 'clear';
    }
}
