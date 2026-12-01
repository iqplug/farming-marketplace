<?php
// ============================================================
// IQP FARMS — Messaging API (buyer ↔ seller, photo/video)
// GET  ?action=threads                    → my conversations
// GET  ?action=thread&id=N&after=M        → messages in a thread (poll via after)
// POST {action:start, seller_id[, order_id, rfq_id]} → open/find a thread
// POST {action:send, thread_id, body}     → text (+ optional media file field 'media')
// POST {action:read, thread_id}           → mark thread read
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

if (!isLoggedIn()) { http_response_code(401); echo json_encode(['success'=>false,'message'=>'Please sign in.']); exit; }
$uid = (int)(auth()['id'] ?? 0);
$isMultipart = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data') !== false;
$in = $isMultipart ? $_POST : (json_decode(file_get_contents('php://input'), true) ?: $_POST);

// CSRF: every state-changing request must carry the session token (form field, JSON field or X-CSRF-Token header).
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    verifyCsrf();
}
$action = $in['action'] ?? ($_GET['action'] ?? '');

function threadGuard(int $tid, int $uid): ?array {
    $t = \DB::fetch('SELECT * FROM msg_threads WHERE id = ?', [$tid]);
    if (!$t || ((int)$t['buyer_id'] !== $uid && (int)$t['seller_id'] !== $uid)) { return null; }
    return $t;
}

try {
    if (!dbTableExists('msg_threads')) { echo json_encode(['success'=>false,'message'=>'Messaging not installed. Run migration_v58.']); exit; }

    // ── LIST THREADS ──
    if ($action === 'threads') {
        $rows = \DB::fetchAll(
            "SELECT t.id, t.buyer_id, t.seller_id, t.subject, t.last_msg_at,
                    bu.name AS buyer_name, su.name AS seller_name,
                    (SELECT body FROM msg_messages m WHERE m.thread_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_body,
                    (SELECT media_type FROM msg_messages m WHERE m.thread_id=t.id ORDER BY m.id DESC LIMIT 1) AS last_media,
                    (SELECT COUNT(*) FROM msg_messages m WHERE m.thread_id=t.id AND m.sender_id<>? AND m.read_at IS NULL) AS unread
             FROM msg_threads t
             LEFT JOIN users bu ON bu.id=t.buyer_id
             LEFT JOIN users su ON su.id=t.seller_id
             WHERE t.buyer_id=? OR t.seller_id=?
             ORDER BY t.last_msg_at DESC LIMIT 40", [$uid, $uid, $uid]);
        $out = [];
        foreach ($rows as $r) {
            $other = (int)$r['buyer_id'] === $uid ? $r['seller_name'] : $r['buyer_name'];
            $preview = $r['last_body'] ? mb_substr($r['last_body'], 0, 60) : ($r['last_media'] ? ('📎 ' . ucfirst((string)$r['last_media'])) : 'No messages yet');
            $out[] = ['id'=>(int)$r['id'], 'with'=>$other ?: 'User', 'preview'=>$preview,
                'unread'=>(int)$r['unread'], 'time'=>$r['last_msg_at'] ? date('M j, H:i', strtotime($r['last_msg_at'])) : ''];
        }
        echo json_encode(['success'=>true, 'threads'=>$out]);
        exit;
    }

    // ── THREAD MESSAGES ──
    if ($action === 'thread') {
        $tid = (int)($_GET['id'] ?? 0);
        $after = (int)($_GET['after'] ?? 0);
        $t = threadGuard($tid, $uid);
        if (!$t) { echo json_encode(['success'=>false,'message'=>'Thread not found.']); exit; }
        $msgs = \DB::fetchAll(
            "SELECT id, sender_id, body, media_path, media_type, created_at
             FROM msg_messages WHERE thread_id=? AND id > ? ORDER BY id ASC LIMIT 100", [$tid, $after]);
        echo json_encode(['success'=>true, 'messages'=>array_map(fn($m)=>[
            'id'=>(int)$m['id'], 'mine'=>(int)$m['sender_id']===$uid, 'body'=>$m['body'],
            'media'=>$m['media_path'] ? '/'.ltrim($m['media_path'],'/') : null, 'media_type'=>$m['media_type'],
            'time'=>date('H:i', strtotime($m['created_at']))], $msgs)]);
        exit;
    }

    // ── START/FIND THREAD ──
    if ($action === 'start') {
        $sellerId = (int)($in['seller_id'] ?? 0);
        if ($sellerId <= 0 || $sellerId === $uid) { echo json_encode(['success'=>false,'message'=>'Invalid recipient.']); exit; }
        $orderId = (int)($in['order_id'] ?? 0) ?: null;
        $rfqId   = (int)($in['rfq_id'] ?? 0) ?: null;
        // buyer is always the current user unless current user is the seller side
        $buyerId = $uid; $sellId = $sellerId;
        $existing = \DB::fetch("SELECT id FROM msg_threads WHERE ((buyer_id=? AND seller_id=?) OR (buyer_id=? AND seller_id=?)) AND (order_id <=> ?) AND (rfq_id <=> ?) LIMIT 1",
            [$buyerId, $sellId, $sellId, $buyerId, $orderId, $rfqId]);
        if ($existing) { echo json_encode(['success'=>true, 'thread_id'=>(int)$existing['id']]); exit; }
        \DB::run("INSERT INTO msg_threads (buyer_id, seller_id, order_id, rfq_id, last_msg_at, created_at) VALUES (?,?,?,?,NOW(),NOW())",
            [$buyerId, $sellId, $orderId, $rfqId]);
        $tid = (int)\DB::fetch("SELECT id FROM msg_threads WHERE buyer_id=? AND seller_id=? ORDER BY id DESC LIMIT 1", [$buyerId, $sellId])['id'];
        echo json_encode(['success'=>true, 'thread_id'=>$tid]);
        exit;
    }

    // ── SEND MESSAGE (text + optional media) ──
    if ($action === 'send') {
        $tid = (int)($in['thread_id'] ?? 0);
        $t = threadGuard($tid, $uid);
        if (!$t) { echo json_encode(['success'=>false,'message'=>'Thread not found.']); exit; }
        if (!rateLimit('msg_send_' . $uid, 30, 60)) { echo json_encode(['success'=>false,'message'=>'Slow down — max 30 messages/min.']); exit; }
        $body = trim((string)($in['body'] ?? ''));
        $mediaPath = null; $mediaType = null;
        if (!empty($_FILES['media']['name'])) {
            $up = uploadMedia($_FILES['media'], 'chat');
            if (!$up) { echo json_encode(['success'=>false,'message'=>'Media rejected: images ≤8MB (jpg/png/webp) or video ≤25MB (mp4/webm/mov).']); exit; }
            $mediaPath = $up['path']; $mediaType = $up['type'];
        }
        if ($body === '' && !$mediaPath) { echo json_encode(['success'=>false,'message'=>'Type a message or attach media.']); exit; }
        \DB::run("INSERT INTO msg_messages (thread_id, sender_id, body, media_path, media_type, created_at) VALUES (?,?,?,?,?,NOW())",
            [$tid, $uid, $body !== '' ? mb_substr($body, 0, 4000) : null, $mediaPath, $mediaType]);
        \DB::run("UPDATE msg_threads SET last_msg_at=NOW() WHERE id=?", [$tid]);
        $recipient = (int)$t['buyer_id'] === $uid ? (int)$t['seller_id'] : (int)$t['buyer_id'];
        if (function_exists('createNotification')) {
            createNotification($recipient, 'message', 'New message', ($body !== '' ? mb_substr($body, 0, 80) : '📎 Sent an attachment'), '/?tab=messages');
        }
        echo json_encode(['success'=>true, 'message'=>'Sent.']);
        exit;
    }

    // ── MARK READ ──
    if ($action === 'read') {
        $tid = (int)($in['thread_id'] ?? 0);
        if (threadGuard($tid, $uid)) {
            \DB::run("UPDATE msg_messages SET read_at=NOW() WHERE thread_id=? AND sender_id<>? AND read_at IS NULL", [$tid, $uid]);
        }
        echo json_encode(['success'=>true]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success'=>false, 'message'=>'Unknown action.']);
} catch (\Throwable $e) {
    error_log('messages api: ' . $e->getMessage());
    echo json_encode(['success'=>false, 'message'=>'Messaging error.']);
}
