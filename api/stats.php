<?php
// IQP FARMS — Homepage numbers (real counts; null when below the display floor set in admin)
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Cache-Control: public, max-age=300');
try {
    echo json_encode(['success' => true, 'stats' => \IqpBox\Services\StatsService::homepage()]);
} catch (\Throwable $e) {
    error_log('stats api: ' . $e->getMessage());
    echo json_encode(['success' => true, 'stats' => ['sellers' => null, 'products' => null, 'paid_orders' => null, 'states' => null]]);
}
