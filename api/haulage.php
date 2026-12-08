<?php
// Haulage board (v12, app/Services/HaulageService.php).
// GET  ?action=board[&place=Lagos]   open loads (anyone; no contact details)
// GET  ?action=mine                  your loads with quotes, and your quotes as a hauler (signed in)
// POST action=post (from_place,to_place,cargo,weight_kg,pickup_date,budget) | accept (quote_id) | cancel (load_id)
// POST action=quote (load_id,price,vehicle,note) | withdraw (load_id)
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\HaulageService as HL;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    $uid = isLoggedIn() ? (int)(auth()['id'] ?? 0) : 0;
    if ($action === 'board') $out(['success' => true, 'loads' => HL::board($uid ?: null, mb_substr((string)($_GET['place'] ?? ''), 0, 60))]);
    if (!$uid) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    if ($action === 'mine') $out(['success' => true, 'loads' => HL::mine($uid), 'quotes' => HL::myQuotes($uid)]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('haulage:' . $action, (string)$uid, 40, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour. Try again later.'], 429);
    $f = fn(string $k) => (string)($_POST[$k] ?? '');
    if ($action === 'post') { HL::post($uid, ['from_place' => $f('from_place'), 'to_place' => $f('to_place'), 'cargo' => $f('cargo'), 'weight_kg' => $f('weight_kg'), 'pickup_date' => $f('pickup_date'), 'budget' => $f('budget')]); $out(['success' => true, 'message' => 'Load posted. Haulers can now quote.']); }
    if ($action === 'quote') { HL::quote($uid, (int)$f('load_id'), (float)str_replace(',', '', $f('price')), $f('vehicle'), $f('note')); $out(['success' => true, 'message' => 'Quote sent. If it is accepted you will see the customer\'s phone number here.']); }
    if ($action === 'withdraw') { HL::withdraw($uid, (int)$f('load_id')); $out(['success' => true, 'message' => 'Quote withdrawn.']); }
    if ($action === 'accept') { HL::accept($uid, (int)$f('quote_id')); $out(['success' => true, 'message' => 'Booked. The hauler\'s phone number is below; call to agree pickup and payment.']); }
    if ($action === 'cancel') { HL::cancel($uid, (int)$f('load_id')); $out(['success' => true, 'message' => 'Load cancelled.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/haulage: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
