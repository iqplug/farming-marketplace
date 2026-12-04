<?php
// Browser error reports from the crash screen. POST JSON {message, url, line, col, stack}. Logged to logs/client_errors.log.
// No session or CSRF needed (a crashed page may have neither); 30 reports per IP per 10 minutes; fields are trimmed.
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405); header('Allow: POST'); echo json_encode(['success' => false]); exit;
}
$ip = \IqpBox\Security\ClientIp::get();
if (!\IqpBox\Security\RateLimiter::hit('client_error', $ip, 30, 600)) {
    http_response_code(429); echo json_encode(['success' => false]); exit;
}
$raw = (string)file_get_contents('php://input', false, null, 0, 16384);
$in = json_decode($raw, true);
if (!is_array($in)) { http_response_code(400); echo json_encode(['success' => false]); exit; }
$clean = fn($v, int $n) => mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v) ?? '', 0, $n);
$entry = [
    'at' => date('c'),
    'ip' => $ip,
    'msg' => $clean($in['message'] ?? '', 500),
    'url' => $clean($in['url'] ?? '', 300),
    'line' => (int)($in['line'] ?? 0),
    'col' => (int)($in['col'] ?? 0),
    'stack' => $clean($in['stack'] ?? '', 2000),
    'ua' => $clean($_SERVER['HTTP_USER_AGENT'] ?? '', 200),
];
$dir = dirname(__DIR__) . '/logs';
if (is_dir($dir) && is_writable($dir)) {
    $file = $dir . '/client_errors.log';
    if (is_file($file) && filesize($file) > 5 * 1024 * 1024) @rename($file, $file . '.1');   // keep it small on shared hosting
    @file_put_contents($file, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
} else {
    error_log('client_error: ' . json_encode($entry));
}
http_response_code(204);
