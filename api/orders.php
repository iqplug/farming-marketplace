<?php
// IQP FARMS — Orders API (seller sales, delivery confirm, wallet ledger)
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if (!isLoggedIn()) { http_response_code(401); echo json_encode(['success' => false, 'message' => 'Please sign in first.']); exit; }
$uid = (int)(auth()['id'] ?? 0);
$in  = json_decode(file_get_contents('php://input'), true) ?: $_POST;

// CSRF: every state-changing request must carry the session token (form field, JSON field or X-CSRF-Token header).
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    verifyCsrf();
}
$action = $in['action'] ?? ($_GET['action'] ?? '');
try {
    if ($action === 'seller_orders') {
        $rows = \DB::fetchAll(
            "SELECT o.id, o.order_ref, o.status, o.payment_status, o.created_at, u.name AS buyer_name, o.shipping_state,
                    SUM(oi.subtotal) AS my_total, COUNT(oi.id) AS my_items
             FROM orders o JOIN order_items oi ON oi.order_id = o.id AND oi.seller_id = ?
             LEFT JOIN users u ON u.id = o.buyer_id
             GROUP BY o.id ORDER BY o.created_at DESC LIMIT 50", [$uid]);
        $out = [];
        foreach ($rows as $r) {
            $items = \DB::fetchAll('SELECT product_name, qty, unit, price, subtotal FROM order_items WHERE order_id = ? AND seller_id = ?', [(int)$r['id'], $uid]);
            $out[] = ['ref' => $r['order_ref'], 'status' => $r['status'], 'payment' => $r['payment_status'],
                'buyer' => $r['buyer_name'] ?: 'Buyer', 'state' => $r['shipping_state'],
                'total' => (float)$r['my_total'], 'date' => date('M j, Y', strtotime($r['created_at'])),
                'items' => array_map(fn($i) => ['name' => $i['product_name'], 'qty' => (int)$i['qty'], 'unit' => $i['unit'], 'subtotal' => (float)$i['subtotal']], $items)];
        }
        echo json_encode(['success' => true, 'orders' => $out]); exit;
    }
    if ($action === 'confirm_delivery') {
        $ref = trim(sanitize($in['ref'] ?? ''));
        $o = $ref !== '' ? \DB::fetch('SELECT id, order_ref, buyer_id, total, status, payment_status FROM orders WHERE order_ref = ?', [$ref]) : null;
        if (!$o || (int)$o['buyer_id'] !== $uid) { echo json_encode(['success'=>false,'message'=>'Order not found.']); exit; }
        if ($o['payment_status'] !== 'paid')     { echo json_encode(['success'=>false,'message'=>'Delivery confirmation unlocks after payment.']); exit; }
        if (!in_array($o['status'], ['shipped','delivered'], true)) { echo json_encode(['success'=>false,'message'=>'Confirm after the order has shipped.']); exit; }
        if ($o['status'] !== 'delivered') {
            \DB::run("UPDATE orders SET status='delivered' WHERE id=?", [(int)$o['id']]);
            \DB::run("INSERT INTO order_events (order_id, event_type, old_value, new_value, created_at) VALUES (?,?,?,?,NOW())", [(int)$o['id'], 'status_changed', $o['status'], 'delivered']);
        }
        $seller = \DB::fetch('SELECT seller_id FROM order_items WHERE order_id=? AND seller_id IS NOT NULL ORDER BY id ASC LIMIT 1', [(int)$o['id']]);
        $sellerId = $seller ? (int)$seller['seller_id'] : null;
        ledgerEntry('RELEASE', (int)$o['id'], $uid, $sellerId, (float)$o['total'], 'Buyer confirmed delivery ' . $o['order_ref']);
        \DB::run("UPDATE escrow_wallets SET amount_released = amount_total, amount_held = 0, status='released', updated_at=NOW() WHERE order_id = ?", [(int)$o['id']]);
        if ($sellerId && function_exists('createNotification')) {
            createNotification($sellerId, 'escrow', 'Escrow released', 'Buyer confirmed delivery of ' . $o['order_ref'] . ' — ₦' . number_format((float)$o['total'], 2) . ' released to your balance.', '/?tab=dashboard');
        }
        if (function_exists('createNotification')) {
            createNotification($uid, 'order', 'Delivery confirmed', 'Thanks! Order ' . $o['order_ref'] . ' is complete. Escrow released to the seller.', '/?tab=order-detail&ref=' . rawurlencode($o['order_ref']));
        }
        if (function_exists('notifyAdmin')) { notifyAdmin('Delivery confirmed', $o['order_ref'] . ' — escrow released (₦' . number_format((float)$o['total'], 2) . ')'); }
        echo json_encode(['success' => true, 'message' => 'Delivery confirmed — escrow released to the seller. Thank you!']); exit;
    }
    if ($action === 'wallet') {
        $rows = dbTableExists('wallet_ledger') ? \DB::fetchAll(
            "SELECT l.entry_type, l.amount_kobo, l.created_at, o.order_ref
             FROM wallet_ledger l LEFT JOIN orders o ON o.id = l.order_id
             WHERE l.buyer_id = ? OR l.seller_id = ?
             ORDER BY l.id DESC LIMIT 30", [$uid, $uid]) : [];
        $tx = [];
        foreach ($rows as $r) {
            $credit = in_array($r['entry_type'], ['RELEASE','REFUND'], true);
            $tx[] = ['desc' => ($r['entry_type'] === 'HOLD' ? 'Escrow hold — ' : ($r['entry_type'] === 'RELEASE' ? 'Escrow release — ' : 'Refund — ')) . ($r['order_ref'] ?: ''),
                'type' => $credit ? 'credit' : 'debit',
                'amt'  => ($credit ? '+' : '-') . '₦' . number_format(((int)$r['amount_kobo']) / 100, 2),
                'date' => date('M j', strtotime($r['created_at']))];
        }
        $bal = dbTableExists('wallet_ledger') ? \DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) AS k FROM wallet_ledger WHERE seller_id = ? AND entry_type = 'RELEASE'", [$uid]) : ['k'=>0];
        echo json_encode(['success' => true, 'transactions' => $tx, 'balance_ngn' => ((int)($bal['k'] ?? 0)) / 100]); exit;
    }
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown action.']);
} catch (\Throwable $e) {
    error_log('orders api: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Service error.']);
}
