<?php

namespace IqpBox\Services;

/**
 * Real weather for each city from Open-Meteo (free, no key, CC BY 4.0, https://open-meteo.com). Cached 30 minutes per
 * city in world_weather, so a busy city makes at most 48 calls a day. If the call fails the world simply shows clear sky.
 */
final class WeatherService
{
    /** Tests replace this with a function (string $url): ?string that returns the body; null = the real network. */
    public static $http = null;

    private static function get(string $url): ?string
    {
        if (self::$http) return (self::$http)($url);
        if (getenv('WEATHER_DISABLED') === '1' || !function_exists('curl_init')) return null;
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6, CURLOPT_CONNECTTIMEOUT => 3]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code === 200 ? (string)$res : null;
    }

    /**
     * 7-day forecast for a city with plain farm notes worked out from the numbers (not from a model). Cached 3 hours.
     * Returns ['city'=>…, 'days'=>[['date','tmax','tmin','rain_mm','rain_chance','wind_kmh','kind','notes'=>[…]]…], 'source', 'at'] or null.
     */
    public static function forecast(int $cityId): ?array
    {
        $c = \DB::fetch('SELECT id,name,country,lat,lng FROM world_cities WHERE id=?', [$cityId]); if (!$c || $c['lat'] === null) return null;
        $row = dbTableExists('weather_forecast') ? \DB::fetch('SELECT data, fetched_at FROM weather_forecast WHERE city_id=?', [$cityId]) : null;
        if ($row && strtotime($row['fetched_at']) > time() - 10800) return json_decode($row['data'], true);
        $body = self::get('https://api.open-meteo.com/v1/forecast?latitude=' . $c['lat'] . '&longitude=' . $c['lng']
            . '&daily=weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,wind_speed_10m_max&timezone=auto&forecast_days=7');
        $j = $body ? json_decode($body, true) : null; $d = $j['daily'] ?? null;
        if (!$d || empty($d['time'])) return $row ? json_decode($row['data'], true) : null;
        $days = [];
        foreach ($d['time'] as $i => $date) {
            $x = ['date' => $date, 'tmax' => $d['temperature_2m_max'][$i] ?? null, 'tmin' => $d['temperature_2m_min'][$i] ?? null,
                  'rain_mm' => (float)($d['precipitation_sum'][$i] ?? 0), 'rain_chance' => $d['precipitation_probability_max'][$i] ?? null,
                  'wind_kmh' => $d['wind_speed_10m_max'][$i] ?? null, 'kind' => self::kind((int)($d['weather_code'][$i] ?? 0))];
            $x['notes'] = self::farmNotes($x);
            $days[] = $x;
        }
        $out = ['city' => ['id' => (int)$c['id'], 'name' => $c['name'], 'country' => $c['country']], 'days' => $days, 'source' => 'Open-Meteo (open-meteo.com, CC BY 4.0)', 'at' => gmdate('c')];
        if (dbTableExists('weather_forecast')) \DB::run('INSERT INTO weather_forecast (city_id,data,fetched_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE data=VALUES(data), fetched_at=NOW()', [$cityId, json_encode($out)]);
        return $out;
    }

    /** Simple, general rules from the day's numbers. They are reminders, not agronomy advice for a specific farm. */
    public static function farmNotes(array $x): array
    {
        $n = [];
        if ($x['rain_mm'] >= 20) $n[] = 'Heavy rain expected: hold off spraying and top-dressing, clear drains, and keep harvested produce under cover.';
        elseif ($x['rain_mm'] >= 5) $n[] = 'Rain likely: spray or apply fertiliser on a dry day so it is not washed off.';
        if ($x['wind_kmh'] !== null && $x['wind_kmh'] >= 25) $n[] = 'Windy: avoid spraying, the drift can damage nearby crops.';
        if ($x['tmax'] !== null && $x['tmax'] >= 35 && $x['rain_mm'] < 1) $n[] = 'Very hot and dry: water early in the morning or late in the day and shade seedlings.';
        if ($x['rain_mm'] < 1 && ($x['rain_chance'] ?? 0) < 20) $n[] = 'Dry day: good for harvesting, drying grain and moving produce.';
        return $n;
    }

    public static function forCity(int $cityId): ?array
    {
        $c = \DB::fetch('SELECT id,lat,lng FROM world_cities WHERE id=?', [$cityId]); if (!$c) return null;
        $row = \DB::fetch('SELECT data, fetched_at FROM world_weather WHERE city_id=?', [$cityId]);
        if ($row && strtotime($row['fetched_at']) > time() - 1800) return json_decode($row['data'], true);
        if (getenv('WEATHER_DISABLED') === '1' || !function_exists('curl_init')) return $row ? json_decode($row['data'], true) : null;
        $url = 'https://api.open-meteo.com/v1/forecast?latitude=' . $c['lat'] . '&longitude=' . $c['lng'] . '&current=temperature_2m,relative_humidity_2m,precipitation,rain,cloud_cover,wind_speed_10m,wind_direction_10m,visibility,weather_code&timezone=auto';
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 3]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        $j = $code === 200 ? json_decode((string)$res, true) : null; $cur = $j['current'] ?? null;
        if (!$cur) { if ($row) \DB::run('UPDATE world_weather SET fetched_at=NOW() WHERE city_id=?', [$cityId]); return $row ? json_decode($row['data'], true) : null; }
        $code = (int)($cur['weather_code'] ?? 0);
        $w = ['temp_c' => $cur['temperature_2m'] ?? null, 'humidity' => $cur['relative_humidity_2m'] ?? null, 'rain_mm' => (float)($cur['rain'] ?? $cur['precipitation'] ?? 0), 'cloud' => (int)($cur['cloud_cover'] ?? 0),
              'wind_kmh' => $cur['wind_speed_10m'] ?? null, 'wind_dir' => $cur['wind_direction_10m'] ?? null, 'visibility_m' => isset($cur['visibility']) ? (int)$cur['visibility'] : null, 'code' => $code, 'kind' => self::kind($code), 'source' => 'Open-Meteo', 'at' => gmdate('c')];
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
