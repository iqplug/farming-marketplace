<?php
// IQP FARMS — IQPScore API. GET ?action=me | ?action=user&id=N (admin)
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/app/Services/IqpScoreService.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

use IqpBox\Services\IqpScoreService;

$action = $_GET['action'] ?? 'me';
try {
    if ($action === 'me') {
        if (!isLoggedIn()) { echo json_encode(['success'=>false,'message'=>'Not logged in.']); exit; }
        $uid = (int)(auth()['id'] ?? 0);
        echo json_encode(['success'=>true,'iqpscore'=>IqpScoreService::getFor($uid)]);
    } elseif ($action === 'user' && isAdmin()) {
        $uid = (int)($_GET['id'] ?? 0);
        if ($uid <= 0) { echo json_encode(['success'=>false,'message'=>'Invalid user id.']); exit; }
        echo json_encode(['success'=>true,'iqpscore'=>IqpScoreService::computeFor($uid)]);
    } else {
        http_response_code(403);
        echo json_encode(['success'=>false,'message'=>'Forbidden.']);
    }
} catch (\Throwable $e) {
    error_log('score api: ' . $e->getMessage());
    echo json_encode(['success'=>false,'message'=>'Score temporarily unavailable.']);
}
