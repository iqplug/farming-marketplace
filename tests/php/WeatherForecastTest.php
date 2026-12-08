<?php
use IqpBox\Services\WeatherService as W;
// v14 Farm weather: 7-day forecast parsed from Open-Meteo's daily answer, cached, with farm reminders from the numbers.
return [
    'forecast parses the daily answer, adds farm notes and caches it' => function () {
        $c = \DB::fetch("SELECT id FROM world_cities WHERE slug='ibadan'"); \DB::run('DELETE FROM weather_forecast WHERE city_id=?', [$c['id']]);
        $calls = 0;
        W::$http = function (string $url) use (&$calls) { $calls++;
            t_assert(str_contains($url, 'daily=') && str_contains($url, 'forecast_days=7'), 'asks for 7 daily values');
            return json_encode(['daily' => ['time' => ['2026-12-09', '2026-12-10'], 'weather_code' => [63, 0], 'temperature_2m_max' => [31.2, 36.5], 'temperature_2m_min' => [23.1, 22.0],
                'precipitation_sum' => [24.0, 0.0], 'precipitation_probability_max' => [90, 5], 'wind_speed_10m_max' => [12.0, 30.0]]]); };
        try {
            $f = W::forecast((int)$c['id']);
            t_equal(count($f['days']), 2, 'two days');
            t_equal($f['days'][0]['kind'], 'rain', 'code 63 is rain');
            t_assert(str_contains(implode(' ', $f['days'][0]['notes']), 'Heavy rain'), 'heavy rain note');
            $n1 = implode(' ', $f['days'][1]['notes']);
            t_assert(str_contains($n1, 'Windy') && str_contains($n1, 'Very hot and dry') && str_contains($n1, 'Dry day'), 'wind, heat and dry-day notes');
            W::forecast((int)$c['id']); t_equal($calls, 1, 'second call within 3 hours uses the cache');
        } finally { W::$http = null; \DB::run('DELETE FROM weather_forecast WHERE city_id=?', [$c['id']]); }
    },
    'no forecast and no cache gives null instead of made-up weather' => function () {
        $c = \DB::fetch("SELECT id FROM world_cities WHERE slug='kano'"); \DB::run('DELETE FROM weather_forecast WHERE city_id=?', [$c['id']]);
        W::$http = fn($u) => null;
        try { t_equal(W::forecast((int)$c['id']), null, 'null when the service does not answer'); } finally { W::$http = null; }
    },
];
