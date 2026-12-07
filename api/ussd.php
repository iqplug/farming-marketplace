<?php
// USSD callback for Africa's Talking (v12, app/Services/UssdService.php). Register:
//   https://YOUR-DOMAIN/api/ussd.php?t=<USSD_CALLBACK_TOKEN>
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\UssdService as U;
header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store');
if (!U::enabled()) { http_response_code(404); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !U::tokenOk((string)($_GET['t'] ?? ''))) { http_response_code(403); exit; }
if (!\IqpBox\Security\RateLimiter::hit('ussd', (string)($_POST['phoneNumber'] ?? 'x'), 60, 3600)) { echo 'END Too many requests. Try again later.'; exit; }
try { echo U::handle(mb_substr((string)($_POST['phoneNumber'] ?? ''), 0, 20), mb_substr((string)($_POST['text'] ?? ''), 0, 60)); }
catch (\Throwable $e) { error_log('ussd: ' . $e->getMessage()); echo 'END Sorry, something went wrong. Please try again.'; }
