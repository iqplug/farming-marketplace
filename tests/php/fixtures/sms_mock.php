<?php
// Stand-in for an SMS provider during tests (php -S 127.0.0.1:8199 tests/php/fixtures/sms_mock.php).
// Saves each request to $SMS_MOCK_FILE and answers with the status in $SMS_MOCK_STATUS (default 201).
$f = getenv('SMS_MOCK_FILE') ?: sys_get_temp_dir() . '/sms_mock.json';
file_put_contents($f, json_encode([
    'uri' => $_SERVER['REQUEST_URI'] ?? '', 'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'auth_user' => $_SERVER['PHP_AUTH_USER'] ?? '', 'auth_pw' => $_SERVER['PHP_AUTH_PW'] ?? '',
    'content_type' => $_SERVER['CONTENT_TYPE'] ?? '', 'body' => file_get_contents('php://input'),
]));
$status = (int)(@file_get_contents($f . '.status') ?: 201);
http_response_code($status);
header('Content-Type: application/json');
echo $status < 300 ? '{"sid":"SMtest","status":"queued"}' : '{"code":20003,"message":"Authenticate"}';
