<?php
// ============================================================
// IQP FARMS — RFQ API (real data: rfqs + rfq_quotes tables)
// GET  ?action=list                  → open RFQs with quote counts
// POST {action:create, ...}          → post an RFQ (logged in)
// POST {action:quote, rfq_id, ...}   → submit a quote (logged in)
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

$in = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// CSRF: every state-changing request must carry the session token (form field, JSON field or X-CSRF-Token header).
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    verifyCsrf();
}
$action = $in['action'] ?? ($_GET['action'] ?? 'list');

// ── LIST (public) ───────────────────────────────────────────
if ($action === 'list') {
    try {
        $rows = \DB::fetchAll(
            "SELECT r.id, r.title, r.quantity, r.unit, r.target_price, r.delivery_state,
                    r.expires_at, r.status, r.created_at,
                    u.name AS buyer_name,
                    (SELECT COUNT(*) FROM rfq_quotes q WHERE q.rfq_id = r.id) AS quotes
             FROM rfqs r
             LEFT JOIN users u ON u.id = r.buyer_id
             WHERE r.status = 'open' AND (r.expires_at IS NULL OR r.expires_at > NOW())
             ORDER BY r.created_at DESC LIMIT 50"
        );
        $out = array_map(fn($r) => [
            'id'      => (int)$r['id'],
            'ref'     => 'RFQ-' . date('Y', strtotime($r['created_at'])) . '-' . str_pad((string)$r['id'], 4, '0', STR_PAD_LEFT),
            'title'   => $r['title'],
            'buyer'   => $r['buyer_name'] ? strtok(trim($r['buyer_name']), ' ') : 'Buyer',   // first name only on the public board
            'qty'     => (float)$r['quantity'],
            'unit'    => $r['unit'] ?: 'MT',
            'budget'  => $r['target_price'] !== null ? (float)$r['target_price'] : null,
            'currency' => $r['currency'] ?? 'NGN', 'incoterm' => $r['incoterm'] ?? null, 'destination' => $r['export_destination'] ?? null,   // v13 C6
            'state'   => $r['delivery_state'],
            'expires' => $r['expires_at'] ? date('M j', strtotime($r['expires_at'])) : null,
            'status'  => $r['status'],
            'quotes'  => (int)$r['quotes'],
        ], $rows);
        echo json_encode(['success' => true, 'rfqs' => $out, 'count' => count($out)]);
    } catch (\Throwable $e) {
        error_log('rfq list: ' . $e->getMessage());
        echo json_encode(['success' => false, 'rfqs' => [], 'message' => 'RFQ board unavailable.']);
    }
    exit;
}

// ── Auth required beyond this point ─────────────────────────
if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please sign in first.']);
    exit;
}
$uid = (int)(auth()['id'] ?? 0);

// ── CREATE RFQ ──────────────────────────────────────────────
if ($action === 'create') {
    if (!rateLimit('rfq_create_' . $uid, 5, 3600)) {
        echo json_encode(['success' => false, 'message' => 'Limit reached: max 5 RFQs per hour.']); exit;
    }
    $title = trim(sanitize($in['title'] ?? ''));
    $qty   = (float)($in['qty'] ?? 0);
    $unit  = in_array(($in['unit'] ?? 'MT'), ['MT','kg','L','units'], true) ? $in['unit'] : 'MT';
    $budget = ($in['budget'] ?? '') !== '' ? (float)$in['budget'] : null;
    $desc  = trim(sanitize($in['description'] ?? ''));
    $state = trim(sanitize($in['delivery_state'] ?? ''));
    $days  = min(60, max(3, (int)($in['expires_days'] ?? 14)));
    // v13 C6: buyers abroad state their budget in US dollars, the trade term and the destination
    $cur   = ($in['currency'] ?? 'NGN') === 'USD' ? 'USD' : 'NGN';
    $inco  = in_array($in['incoterm'] ?? '', ['FOB', 'EXW', 'CIF', 'FCA'], true) ? $in['incoterm'] : null;
    $dest  = array_key_exists((string)($in['destination'] ?? ''), \IqpBox\Services\ExportService::DESTINATIONS) ? (string)$in['destination'] : null;

    if (mb_strlen($title) < 8)  { echo json_encode(['success'=>false,'message'=>'Title too short (min 8 chars).']); exit; }
    if ($qty <= 0)              { echo json_encode(['success'=>false,'message'=>'Quantity must be greater than 0.']); exit; }
    if (mb_strlen($desc) < 15)  { echo json_encode(['success'=>false,'message'=>'Describe your requirement (min 15 chars).']); exit; }

    try {
        \DB::insert(
            "INSERT INTO rfqs (buyer_id, title, description, target_price, quantity, unit, delivery_state, expires_at, status, created_at, currency, incoterm, export_destination)
             VALUES (?,?,?,?,?,?,?, DATE_ADD(NOW(), INTERVAL ? DAY), 'open', NOW(), ?, ?, ?)",
            [$uid, $title, $desc, $budget, $qty, $unit, $state, $days, $cur, $inco, $dest]
        );
        if (function_exists('logActivity')) { logActivity('rfq_create', "RFQ posted: {$title}"); }
        if (function_exists('notifyAdmin')) { notifyAdmin('New RFQ posted', "{$title} — qty {$qty}{$unit}" . ($budget ? ", budget " . ($cur === 'USD' ? '$' : '₦') . number_format($budget) : '') . ($inco ? " {$inco}" : '') . ($dest ? " to {$dest}" : '')); }
        echo json_encode(['success' => true, 'message' => 'RFQ posted. Sellers can now quote.']);
    } catch (\Throwable $e) {
        error_log('rfq create: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Could not post RFQ. Try again.']);
    }
    exit;
}

// ── SUBMIT QUOTE ────────────────────────────────────────────
if ($action === 'quote') {
    if (!rateLimit('rfq_quote_' . $uid, 10, 3600)) {
        echo json_encode(['success' => false, 'message' => 'Limit reached: max 10 quotes per hour.']); exit;
    }
    $rfqId = (int)($in['rfq_id'] ?? 0);
    $price = (float)($in['unit_price'] ?? 0);
    $qty   = (float)($in['qty_offer'] ?? 0);
    $lead  = min(120, max(1, (int)($in['lead_time_days'] ?? 7)));
    $msg   = trim(sanitize($in['message'] ?? ''));

    if ($rfqId <= 0 || $price <= 0 || $qty <= 0) {
        echo json_encode(['success' => false, 'message' => 'Provide RFQ, unit price and quantity.']); exit;
    }
    // optional sample photo (was referenced but never set, so every quote failed before stage 3)
    $samplePath = null; $sampleType = null;
    if (!empty($_FILES['sample']['name'])) {
        $samplePath = uploadImage($_FILES['sample'], 'samples');
        if (!$samplePath) { echo json_encode(['success' => false, 'message' => 'The sample photo was not accepted. Use a JPG, PNG or WebP under 5 MB.']); exit; }
        $sampleType = 'image';
    }
    try {
        $rfq = \DB::fetch("SELECT id, buyer_id, status FROM rfqs WHERE id = ?", [$rfqId]);
        if (!$rfq || $rfq['status'] !== 'open') { echo json_encode(['success'=>false,'message'=>'RFQ not open.']); exit; }
        if ((int)$rfq['buyer_id'] === $uid)     { echo json_encode(['success'=>false,'message'=>'You cannot quote your own RFQ.']); exit; }

        \DB::run(
            "INSERT INTO rfq_quotes (rfq_id, seller_id, unit_price, qty_offer, lead_time_days, message, sample_path, sample_type, status, created_at)
             VALUES (?,?,?,?,?,?,?,?, 'submitted', NOW())
             ON DUPLICATE KEY UPDATE unit_price=VALUES(unit_price), qty_offer=VALUES(qty_offer),
               lead_time_days=VALUES(lead_time_days), message=VALUES(message), sample_path=VALUES(sample_path), sample_type=VALUES(sample_type), status='submitted'",
            [$rfqId, $uid, $price, $qty, $lead, $msg, $samplePath, $sampleType]
        );

        // IQPScore trigger — RFQ response affects response-time component
        try {
            require_once dirname(__DIR__) . '/app/Services/IqpScoreService.php';
            \IqpBox\Services\IqpScoreService::computeFor($uid);
        } catch (\Throwable $e) { error_log('iqpscore on quote: ' . $e->getMessage()); }

        if (function_exists('notifyAdmin')) { notifyAdmin('New RFQ quote', "Quote on RFQ #{$rfqId}: ₦" . number_format($price) . "/unit × {$qty}"); }
        if (function_exists('createNotification')) {
            createNotification((int)$rfq['buyer_id'], 'rfq', 'New quote received', "A seller quoted ₦" . number_format($price) . "/unit on your RFQ #{$rfqId}.", '/?tab=marketplace');
            \IqpBox\Services\RealtimeService::publishUser((int)$rfq['buyer_id'], ['t' => 'trade']);
        }
        echo json_encode(['success' => true, 'message' => 'Quote submitted. The buyer will be notified.']);
    } catch (\Throwable $e) {
        error_log('rfq quote: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Could not submit quote.']);
    }
    exit;
}

// ── BUYER: my RFQs with quotes ──
if ($action === 'my_rfqs') {
    $rfqRows = \DB::fetchAll("SELECT id, title, quantity, unit, target_price, status, created_at FROM rfqs WHERE buyer_id = ? ORDER BY created_at DESC LIMIT 25", [$uid]);
    $out = [];
    foreach ($rfqRows as $r) {
        $quotes = \DB::fetchAll(
            "SELECT q.id, q.seller_id, q.unit_price, q.qty_offer, q.lead_time_days, q.message, q.sample_path, q.sample_type, q.status, u.name AS seller_name
             FROM rfq_quotes q LEFT JOIN users u ON u.id = q.seller_id
             WHERE q.rfq_id = ? ORDER BY q.unit_price ASC", [(int)$r['id']]);
        $out[] = ['id' => (int)$r['id'], 'title' => $r['title'],
            'qty' => (float)$r['quantity'] . ' ' . ($r['unit'] ?: 'MT'),
            'status' => $r['status'], 'created' => date('M j', strtotime($r['created_at'])),
            'quotes' => array_map(fn($q) => ['id' => (int)$q['id'], 'seller_id' => (int)$q['seller_id'], 'seller' => $q['seller_name'] ?: 'Seller',
                'price' => (float)$q['unit_price'], 'qty' => (float)$q['qty_offer'], 'lead' => (int)$q['lead_time_days'],
                'msg' => $q['message'], 'sample' => $q['sample_path'] ? '/'.ltrim($q['sample_path'],'/') : null, 'sample_type' => $q['sample_type'], 'status' => $q['status']], $quotes)];
    }
    echo json_encode(['success' => true, 'rfqs' => $out]);
    exit;
}
// ── SELLER: quotes I have sent ──
if ($action === 'my_quotes') {
    $rows = \DB::fetchAll(
        "SELECT q.id, q.unit_price, q.qty_offer, q.status, q.created_at, r.title, r.status AS rfq_status
         FROM rfq_quotes q JOIN rfqs r ON r.id = q.rfq_id WHERE q.seller_id = ? ORDER BY q.created_at DESC LIMIT 25", [$uid]);
    echo json_encode(['success' => true, 'quotes' => array_map(fn($q) => ['title' => $q['title'],
        'price' => (float)$q['unit_price'], 'qty' => (float)$q['qty_offer'], 'status' => $q['status'],
        'rfq_status' => $q['rfq_status'], 'date' => date('M j', strtotime($q['created_at']))], $rows)]);
    exit;
}
// ── BUYER: accept a quote → draft order ──
if ($action === 'accept') {
    $qid = (int)($in['quote_id'] ?? 0);
    // One transaction with the request row locked: two clicks or two tabs cannot make two orders for one request.
    $pdo = \DB::conn();
    try {
        $pdo->beginTransaction();
        $q = $qid > 0 ? \DB::fetch(
            "SELECT q.id, q.rfq_id, q.seller_id, q.unit_price, q.qty_offer, q.status, r.buyer_id, r.title, r.unit, r.status AS rfq_status
             FROM rfq_quotes q JOIN rfqs r ON r.id = q.rfq_id WHERE q.id = ? FOR UPDATE", [$qid]) : null;
        if ($q) \DB::fetch('SELECT id FROM rfqs WHERE id = ? FOR UPDATE', [(int)$q['rfq_id']]);
        $q = $q ? \DB::fetch("SELECT q.id, q.rfq_id, q.seller_id, q.unit_price, q.qty_offer, q.status, r.buyer_id, r.title, r.unit, r.status AS rfq_status
             FROM rfq_quotes q JOIN rfqs r ON r.id = q.rfq_id WHERE q.id = ?", [$qid]) : null;   // fresh read under the lock
        $stop = !$q || (int)$q['buyer_id'] !== $uid ? 'Quote not found.' : ($q['rfq_status'] !== 'open' ? 'This request is closed: a quote was already accepted.' : ($q['status'] === 'accepted' ? 'Quote already accepted.' : null));
        if ($stop) { $pdo->rollBack(); echo json_encode(['success' => false, 'message' => $stop]); exit; }
        $qty = (float)$q['qty_offer'];
        $total = round((float)$q['unit_price'] * $qty, 2);
        $ref = 'IQP-' . strtoupper(bin2hex(random_bytes(4)));
        $me = \DB::fetch('SELECT name, email, phone FROM users WHERE id = ?', [$uid]);
        \DB::run("INSERT INTO orders (order_ref, buyer_id, subtotal, shipping_cost, total, status, payment_status, shipping_name, shipping_email, shipping_phone, created_at)
                  VALUES (?,?,?,0,?,'pending','unpaid',?,?,?,NOW())",
            [$ref, $uid, $total, $total, (string)($me['name'] ?? ''), (string)($me['email'] ?? ''), (string)($me['phone'] ?? '')]);
        $oid = (int)\DB::fetch('SELECT id FROM orders WHERE order_ref = ?', [$ref])['id'];
        // order_items.qty is a whole number: a fractional quantity (0.4 MT) becomes one line "1 lot of 0.4 MT" at the lot price
        $whole = abs($qty - round($qty)) < 1e-9 && $qty >= 1;
        $unit = $q['unit'] ?: 'MT';
        \DB::run("INSERT INTO order_items (order_id, product_id, seller_id, product_name, unit, price, qty, subtotal) VALUES (?,NULL,?,?,?,?,?,?)",
            [$oid, (int)$q['seller_id'], mb_substr('RFQ: ' . $q['title'] . ($whole ? '' : ' (' . rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.') . ' ' . $unit . ')'), 0, 255),
             $whole ? $unit : 'lot', $whole ? (float)$q['unit_price'] : $total, $whole ? (int)round($qty) : 1, $total]);
        \DB::run("INSERT INTO order_events (order_id, actor_id, event_type, old_status, new_status, payload_json) VALUES (?,?,?,?,?,?)", [$oid, $uid, 'created_from_rfq', null, 'pending', json_encode(['quote' => $qid, 'rfq' => (int)$q['rfq_id']])]);
        \DB::run("UPDATE rfq_quotes SET status='accepted' WHERE id = ?", [$qid]);
        \DB::run("UPDATE rfq_quotes SET status='declined' WHERE rfq_id = ? AND id <> ? AND status='submitted'", [(int)$q['rfq_id'], $qid]);
        \DB::run("UPDATE rfqs SET status='awarded' WHERE id = ?", [(int)$q['rfq_id']]);
        $pdo->commit();
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('rfq accept: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Could not accept the quote. Please try again.']); exit;
    }
    if (function_exists('createNotification')) {
        createNotification((int)$q['seller_id'], 'rfq', 'Your quote was accepted',
            'Your quote for "' . $q['title'] . '" was accepted. Order ' . $ref . ' (₦' . number_format($total, 2) . ') is waiting for the buyer to pay.', '/dashboard');
        createNotification($uid, 'order', 'Order created from your request',
            'Order ' . $ref . ' was created from the quote you accepted (₦' . number_format($total, 2) . '). Pay to start it; the money is held in escrow.', '/orders/' . rawurlencode($ref));
    }
    if (function_exists('notifyAdmin')) { notifyAdmin('RFQ awarded', $q['title'] . ': order ' . $ref . ' (₦' . number_format($total, 2) . ')'); }
    echo json_encode(['success' => true, 'message' => 'Quote accepted. Order ' . $ref . ' is ready to pay; the money is held in escrow.', 'ref' => $ref]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
