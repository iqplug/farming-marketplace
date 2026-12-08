<?php
// v13 A3 saved baskets and repeat orders (app/Services/BasketService.php). Signed in.
// GET  ?action=mine | ?action=spend[&months=6][&format=csv]
// POST action=from_order ref name | to_cart id | schedule id schedule=none|weekly|biweekly | delete id
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\BasketService as BK;
$out = function (array $a, int $code = 200) { header('Content-Type: application/json'); header('Cache-Control: no-store'); http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? 'mine'));
    if ($action === 'mine') $out(['success' => true, 'baskets' => BK::mine($uid)]);
    if ($action === 'spend') {
        $rows = BK::spend($uid, (int)($_GET['months'] ?? 6));
        if (($_GET['format'] ?? '') === 'csv') {
            header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="iqp-spend.csv"'); header('Cache-Control: no-store');
            $f = fopen('php://output', 'w'); fputcsv($f, ['Month', 'Category', 'Orders', 'Spend (NGN)']);
            foreach ($rows as $r) fputcsv($f, [$r['month'], preg_replace('/^[=+\-@]/', "'$0", (string)$r['category']), $r['orders'], number_format((float)$r['total'], 2, '.', '')]);
            exit;
        }
        $out(['success' => true, 'spend' => $rows]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('baskets', (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'from_order') { BK::fromOrder($uid, (string)($_POST['ref'] ?? ''), (string)($_POST['name'] ?? '')); $out(['success' => true, 'message' => 'Basket saved. Reorder it from Dashboard → Baskets.']); }
    if ($action === 'to_cart') {
        $r = BK::toCart($uid, $id);
        $msg = count($r['added']) . ' product(s) added to your cart.' . ($r['skipped'] ? ' Not available: ' . implode(', ', $r['skipped']) . '.' : '')
             . ($r['price_changes'] ? ' Price went up more than 10%: ' . implode(', ', array_map(fn($c) => $c['name'] . ' (₦' . number_format($c['was']) . ' → ₦' . number_format($c['now']) . ')', $r['price_changes'])) . '.' : '');
        $out(['success' => true, 'message' => $msg] + $r);
    }
    if ($action === 'schedule') { BK::setSchedule($uid, $id, (string)($_POST['schedule'] ?? 'none')); $out(['success' => true, 'message' => 'Saved. We put the basket in your cart on the day and tell you; nothing is charged until you pay.']); }
    if ($action === 'delete') { BK::delete($uid, $id); $out(['success' => true, 'message' => 'Basket deleted.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/baskets: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
