<?php
require_once dirname(__DIR__) . '/config/helpers.php';
requireLogin('/index.html?tab=login');
$user = auth();
$isAdmin = isAdmin();

$orderRef = sanitize($_GET['ref'] ?? '');
$orderDetail = null;
$orderItems = [];
$orderEvents = [];
$orderShipments = [];

if ($orderRef) {
    $orderDetail = getOrderByRef($orderRef);
    if (!$orderDetail) {
        flash('error', 'Order not found.');
        redirect('/orders.php');
    }
    $authorized = $isAdmin || $orderDetail['buyer_id'] === $user['id'] || \DB::fetch('SELECT 1 FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [$orderDetail['id'], $user['id']]);
    if (!$authorized) {
        flash('error', 'You are not authorized to view this order.');
        redirect('/orders.php');
    }
    $orderItems = \DB::fetchAll(
        'SELECT oi.*, u.name AS seller_name
         FROM order_items oi
         LEFT JOIN users u ON u.id = oi.seller_id
         WHERE oi.order_id = ?
         ORDER BY oi.id ASC',
        [$orderDetail['id']]
    );
    $orderEvents = getOrderEvents((int)$orderDetail['id']);
    $orderShipments = getOrderShipments((int)$orderDetail['id']);
} else {
    if ($isAdmin) {
        $orders = \DB::fetchAll(
            'SELECT o.*, u.name AS buyer_name, o.created_at FROM orders o
             LEFT JOIN users u ON u.id=o.buyer_id
             ORDER BY o.created_at DESC LIMIT 120'
        );
    } elseif (in_array($user['role'], ['farmer','wholesaler'], true)) {
        $orders = \DB::fetchAll(
            'SELECT o.*, u.name AS buyer_name, s.name AS seller_name
             FROM orders o
             JOIN order_items oi ON oi.order_id=o.id
             JOIN users s ON s.id=oi.seller_id
             LEFT JOIN users u ON u.id=o.buyer_id
             WHERE oi.seller_id = ?
             GROUP BY o.id
             ORDER BY o.created_at DESC LIMIT 120',
            [$user['id']]
        );
    } else {
        $orders = \DB::fetchAll(
            'SELECT o.*, u.name AS buyer_name
             FROM orders o
             LEFT JOIN users u ON u.id=o.buyer_id
             WHERE o.buyer_id = ?
             ORDER BY o.created_at DESC LIMIT 120',
            [$user['id']]
        );
    }
    $ordersCount = count($orders);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title><?= $orderDetail ? 'Order ' . h($orderDetail['order_ref']) : 'Orders' ?> — IQP Farms Ltd</title>
  <meta name="description" content="<?= $orderDetail ? 'Order details and tracking information for ' . h($orderDetail['order_ref']) : 'Order management workspace for IQP Farms Ltd.' ?>" />
  <link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
  <link rel="stylesheet" href="<?= asset_url('/assets/css/admin-ui.css') ?>" />
  <style>
    .badge{display:inline-flex;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
    .badge-paid{background:#113f22;color:#a7f3d0}.badge-unpaid{background:#4b1d11;color:#fecaca}
    .badge-processing{background:#13323d;color:#bae6fd}.badge-delivered{background:#143d24;color:#dcfce7}
    .badge-cancelled{background:#2f1316;color:#fecaca}.badge-info{background:#1e3a8a;color:#bfdbfe}
    .timeline-item{border-left:2px solid #22c55e;padding-left:16px;margin-bottom:18px}
    .timeline-item time{display:block;color:#94a3b8;font-size:12px;margin-bottom:6px}
    .split-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}.split-grid .card{margin-bottom:0}
    .summary-list{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:18px 0}
    .summary-card{background:#04120a;border:1px solid #16442e;border-radius:16px;padding:16px}
    .summary-card strong{display:block;font-size:13px;color:#a7f3d0;margin-bottom:6px}
    .summary-card span{font-size:18px;font-weight:700}
    a.order-link{color:#22c55e;text-decoration:none;font-weight:700}
    @media(max-width:900px){.split-grid{grid-template-columns:1fr}}
  </style>
</head>
<body class="admin-module">
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main id="main" class="page-wrap page-wrap--wide">
  <div class="section-header">
    <div>
      <h1><?= $orderDetail ? 'Order Detail' : 'Order Management' ?></h1>
      <p><?= $orderDetail ? 'Review fulfillment updates, shipment tracking and timeline events for your selected order.' : 'Track all orders, payment status, and fulfillment details for buyers or sellers in the IQP ecosystem.' ?></p>
    </div>
    <div style="display:flex;gap:12px;flex-wrap:wrap">
      <?php if ($orderDetail): ?>
        <a href="/orders.php" class="btn">Back to Orders</a>
      <?php endif; ?>
      <a href="/admin/business.php" class="btn btn-green">Back to Business OS</a>
    </div>
  </div>

  <?php if ($orderDetail): ?>
    <div class="card">
      <div class="split-grid">
        <div>
          <h2>Order <?= h($orderDetail['order_ref']) ?></h2>
          <p><strong>Buyer:</strong> <?= h($orderDetail['buyer_name'] ?? 'N/A') ?></p>
          <p><strong>Status:</strong> <span class="badge badge-<?= strtolower($orderDetail['status']) ?>"><?= h(ucfirst($orderDetail['status'])) ?></span></p>
          <p><strong>Payment:</strong> <span class="badge badge-<?= $orderDetail['payment_status'] === 'paid' ? 'paid' : 'unpaid' ?>"><?= h(ucfirst($orderDetail['payment_status'])) ?></span></p>
          <p><strong>Total:</strong> <?= fmt((float)$orderDetail['total']) ?></p>
        </div>
        <div>
          <h3>Shipping</h3>
          <p><strong>Name:</strong> <?= h($orderDetail['shipping_name'] ?? 'N/A') ?></p>
          <p><strong>Email:</strong> <?= h($orderDetail['shipping_email'] ?? 'N/A') ?></p>
          <p><strong>Phone:</strong> <?= h($orderDetail['shipping_phone'] ?? 'N/A') ?></p>
          <p><strong>Address:</strong> <?= h($orderDetail['shipping_addr'] ?? 'N/A') ?></p>
        </div>
      </div>
    </div>

    <div class="card">
      <h2>Items</h2>
      <table>
        <thead><tr><th>Product</th><th>Seller</th><th>Qty</th><th>Unit</th><th>Price</th><th>Subtotal</th></tr></thead>
        <tbody>
          <?php if (empty($orderItems)): ?>
            <tr><td colspan="6" style="color:#6b7280;">No order items available.</td></tr>
          <?php else: foreach ($orderItems as $item): ?>
            <tr>
              <td><?= h($item['product_name'] ?? 'Unknown') ?></td>
              <td><?= h($item['seller_name'] ?? 'Unknown') ?></td>
              <td><?= h((string)$item['qty']) ?></td>
              <td><?= h($item['unit'] ?? '') ?></td>
              <td><?= fmt((float)$item['price']) ?></td>
              <td><?= fmt((float)$item['subtotal']) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>

    <div class="split-grid">
      <div class="card">
        <h2>Tracking Timeline</h2>
        <?php if (empty($orderEvents)): ?>
          <p style="color:#6b7280;">No tracking events have been recorded yet.</p>
        <?php else: foreach ($orderEvents as $event): ?>
          <div class="timeline-item">
            <time><?= h(date('d M Y H:i', strtotime($event['created_at']))) ?></time>
            <div class="badge <?= orderEventBadgeClass($event['event_type']) ?>" style="margin-bottom:10px"><?= h(str_replace('_', ' ', ucfirst($event['event_type']))) ?></div>
            <p><?= h(formatOrderEvent($event)) ?></p>
            <?php if (!empty($event['actor_name'])): ?><p style="margin:0;color:#94a3b8;font-size:12px">Recorded by: <?= h($event['actor_name']) ?></p><?php endif; ?>
          </div>
        <?php endforeach; endif; ?>
      </div>

      <div class="card">
        <h2>Shipments</h2>
        <?php if (empty($orderShipments)): ?>
          <p style="color:#6b7280;">No shipment details have been captured yet.</p>
        <?php else: ?>
          <table>
            <thead><tr><th>Carrier</th><th>Tracking</th><th>Status</th><th>Shipped</th><th>Recorded</th></tr></thead>
            <tbody>
              <?php foreach ($orderShipments as $shipment): ?>
                <tr>
                  <td><?= h($shipment['carrier'] ?? 'N/A') ?></td>
                  <td><?= h($shipment['tracking_number'] ?? 'N/A') ?></td>
                  <td><span class="badge badge-<?= strtolower($shipment['status'] ?? 'pending') ?>"><?= h(ucfirst($shipment['status'] ?? 'pending')) ?></span></td>
                  <td><?= h($shipment['shipped_at'] ?? '-') ?></td>
                  <td><?= h($shipment['created_at'] ?? '-') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </div>
  <?php else: ?>
    <div class="card">
      <h2>Showing <?= h((string)$ordersCount) ?> order<?= $ordersCount === 1 ? '' : 's' ?></h2>
      <table>
        <thead>
          <tr>
            <th>Order Ref</th>
            <th>Buyer</th>
            <th>Status</th>
            <th>Payment</th>
            <th>Total</th>
            <th>Created</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($orders)): ?>
            <tr><td colspan="6"><div class="empty-state"><p class="empty-state__title">No orders yet</p><p class="empty-state__text">Orders you place or receive will appear here.</p><a href="/index.html" class="btn btn-green">Browse marketplace</a></div></td></tr>
          <?php else: foreach ($orders as $order): ?>
          <tr>
            <td><a class="order-link" href="/orders.php?ref=<?= h($order['order_ref']) ?>"><?= h($order['order_ref']) ?></a></td>
            <td><?= h($order['buyer_name'] ?? 'N/A') ?></td>
            <td><span class="badge badge-<?= strtolower($order['status']) ?>"><?= h(ucfirst($order['status'])) ?></span></td>
            <td><span class="badge badge-<?= $order['payment_status'] === 'paid' ? 'paid' : 'unpaid' ?>"><?= h(ucfirst($order['payment_status'])) ?></span></td>
            <td><?= fmt((float)$order['total']) ?></td>
            <td><?= h(date('d M Y', strtotime($order['created_at']))) ?></td>
          </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</main>
<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body>
</html>
