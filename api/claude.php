<?php
// ============================================================
// IQP FARMS — Claude API proxy (avoids browser CORS)
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if (!rateLimit('claude_proxy_' . ($_SERVER['REMOTE_ADDR'] ?? ''), 15, 60)) {
    http_response_code(429);
    echo json_encode(['error' => ['message' => 'Rate limited']]);
    exit;
}

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode(['error' => ['message' => 'Invalid JSON body']]);
    exit;
}

$apiKey = getenv('ANTHROPIC_API_KEY') ?: getenv('CLAUDE_API') ?: (defined('CLAUDE_API_KEY') ? CLAUDE_API_KEY : '');
if ($apiKey === '') {
    http_response_code(503);
    echo json_encode(['error' => ['message' => 'AI not configured']]);
    exit;
}

$ch = curl_init('https://api.anthropic.com/v1/messages');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => [
        'Content-Type: application/json',
        'x-api-key: ' . $apiKey,
        'anthropic-version: 2023-06-01',
    ],
    CURLOPT_POSTFIELDS => json_encode($input),
    CURLOPT_SSL_VERIFYPEER => true,
]);
$response = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
if ($response === false) {
    http_response_code(503);
    echo json_encode(['error' => ['message' => 'AI connection error']]);
    curl_close($ch);
    exit;
}
curl_close($ch);
http_response_code($httpCode ?: 200);
echo $response;
