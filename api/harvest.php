<?php
// v13 C5 harvest calendar (app/Services/HarvestService.php). GET ?action=season[&month=N] | all
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json'); header('Cache-Control: public, max-age=3600');
try {
    $a = (string)($_GET['action'] ?? 'season');
    $rows = $a === 'all' ? \IqpBox\Services\HarvestService::all() : \IqpBox\Services\HarvestService::inSeason(((int)($_GET['month'] ?? 0)) ?: null);
    echo json_encode(['success' => true, 'month' => (int)date('n'), 'crops' => array_map(fn($r) => ['crop' => $r['crop'], 'keywords' => explode(',', (string)$r['keywords']), 'region' => $r['region'],
        'months' => array_map('intval', explode(',', (string)$r['months'])), 'source' => $r['source_title'], 'url' => $r['source_url']], $rows)]);
} catch (\Throwable $e) { error_log('api/harvest: ' . $e->getMessage()); http_response_code(500); echo json_encode(['success' => false]); }
