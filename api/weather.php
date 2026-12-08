<?php
// v14 Farm weather: GET ?action=cities | ?city=<id or slug> → 7-day forecast with farm notes (WeatherService::forecast).
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
try {
    if (($_GET['action'] ?? '') === 'cities') {
        header('Cache-Control: public, max-age=86400');
        echo json_encode(['success' => true, 'cities' => \DB::fetchAll("SELECT id, slug, name, country FROM world_cities WHERE lat IS NOT NULL ORDER BY country = 'Nigeria' DESC, country, name")]);
        exit;
    }
    if (!rateLimit('weather:' . ($_SERVER['REMOTE_ADDR'] ?? ''), 60, 60)) { http_response_code(429); echo json_encode(['success' => false, 'message' => 'Too many requests. Wait a minute.']); exit; }
    $q = (string)($_GET['city'] ?? '');
    $c = ctype_digit($q) ? \DB::fetch('SELECT id FROM world_cities WHERE id=?', [(int)$q]) : \DB::fetch('SELECT id FROM world_cities WHERE slug=?', [$q]);
    if (!$c) { http_response_code(404); echo json_encode(['success' => false, 'message' => 'Choose a city.']); exit; }
    $f = \IqpBox\Services\WeatherService::forecast((int)$c['id']);
    if (!$f) { echo json_encode(['success' => false, 'message' => 'The forecast could not be loaded right now. Try again later.']); exit; }
    header('Cache-Control: public, max-age=1800');
    echo json_encode(['success' => true] + $f);
} catch (\Throwable $e) { error_log('api/weather: ' . $e->getMessage()); http_response_code(500); echo json_encode(['success' => false]); }
