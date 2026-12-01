<?php
// ============================================================
// IQP FARMS — Notifications API (real notifications table)
// GET  ?action=list          → user's notifications + unread count
// POST {action:read, id}     → mark one read
// POST {action:read_all}     → mark all read
// POST {action:add_alert, product_id, target_price}  → create price alert
// GET  ?action=alerts        → user's active price alerts
// POST {action:del_alert, id}→ remove a price alert
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit;
}
$uid = (int)(auth()['id'] ?? 0);
$in  = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// CSRF: every state-changing request must carry the session token (form field, JSON field or X-CSRF-Token header).
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    verifyCsrf();
}
$action = $in['action'] ?? ($_GET['action'] ?? 'list');

try {
    // ── LIST notifications ──
    if ($action === 'list') {
        $rows = dbTableExists('notifications') ? \DB::fetchAll(
            'SELECT id, type, title, message, link, is_read, created_at
             FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50',
            [$uid]
        ) : [];
        $unread = 0;
        $out = [];
        foreach ($rows as $r) {
            if (!(int)$r['is_read']) { $unread++; }
            $out[] = [
                'id'      => (int)$r['id'],
                'type'    => $r['type'],
                'icon'    => notifIcon($r['type']),
                'title'   => $r['title'],
                'desc'    => $r['message'],
                'link'    => $r['link'],
                'read'    => (bool)(int)$r['is_read'],
                'time'    => timeAgo($r['created_at']),
            ];
        }
        echo json_encode(['success' => true, 'notifications' => $out, 'unread' => $unread]);
        exit;
    }

    // ── MARK one read ──
    if ($action === 'read') {
        $id = (int)($in['id'] ?? 0);
        \DB::run('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?', [$id, $uid]);
        echo json_encode(['success' => true]);
        exit;
    }

    // ── MARK all read ──
    if ($action === 'read_all') {
        \DB::run('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$uid]);
        echo json_encode(['success' => true]);
        exit;
    }

    // ── ADD price alert ──
    if ($action === 'add_alert') {
        if (!dbTableExists('price_alerts')) { echo json_encode(['success'=>false,'message'=>'Alerts unavailable.']); exit; }
        $pid = (int)($in['product_id'] ?? 0);
        $target = (float)($in['target_price'] ?? 0);
        if ($pid <= 0 || $target <= 0) { echo json_encode(['success'=>false,'message'=>'Pick a product and target price.']); exit; }
        // dedupe
        $exists = \DB::fetch('SELECT id FROM price_alerts WHERE user_id=? AND product_id=? AND active=1', [$uid, $pid]);
        if ($exists) {
            \DB::run('UPDATE price_alerts SET target_price=? WHERE id=?', [$target, $exists['id']]);
        } else {
            \DB::run('INSERT INTO price_alerts (user_id, product_id, target_price, active) VALUES (?,?,?,1)', [$uid, $pid, $target]);
        }
        createNotification($uid, 'alert', 'Price alert set', 'We\'ll notify you when the price hits your target.', null);
        echo json_encode(['success' => true, 'message' => 'Price alert saved.']);
        exit;
    }

    // ── LIST price alerts ──
    if ($action === 'alerts') {
        $rows = dbTableExists('price_alerts') ? \DB::fetchAll(
            'SELECT pa.id, pa.target_price, pa.active, p.name AS product, p.price AS current_price, p.unit
             FROM price_alerts pa JOIN products p ON p.id = pa.product_id
             WHERE pa.user_id = ? AND pa.active = 1 ORDER BY pa.created_at DESC',
            [$uid]
        ) : [];
        echo json_encode(['success' => true, 'alerts' => array_map(fn($r) => [
            'id' => (int)$r['id'], 'product' => $r['product'],
            'target' => (float)$r['target_price'], 'current' => (float)$r['current_price'],
            'unit' => $r['unit'],
            'hit' => (float)$r['current_price'] <= (float)$r['target_price'],
        ], $rows)]);
        exit;
    }

    // ── DELETE price alert ──
    if ($action === 'del_alert') {
        $id = (int)($in['id'] ?? 0);
        \DB::run('UPDATE price_alerts SET active = 0 WHERE id = ? AND user_id = ?', [$id, $uid]);
        echo json_encode(['success' => true, 'message' => 'Alert removed.']);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);

} catch (\Throwable $e) {
    error_log('notifications api: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Notification service error.']);
}

// ── helpers (local) ──
function notifIcon(string $type): string {
    return match ($type) {
        'order' => '📦', 'payment' => '💳', 'ai' => '🤖', 'alert' => '🔔',
        'rfq' => '📝', 'dispute' => '⚖️', 'escrow' => '🔒', default => '🔔',
    };
}
function timeAgo(string $ts): string {
    $s = time() - strtotime($ts);
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s/60) . 'm ago';
    if ($s < 86400) return floor($s/3600) . 'h ago';
    if ($s < 604800) return floor($s/86400) . 'd ago';
    return date('M j', strtotime($ts));
}
