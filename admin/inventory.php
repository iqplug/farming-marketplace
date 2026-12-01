<?php
require_once __DIR__ . '/../config/helpers.php';
requireAdmin('/admin/login.php');

$hasInventory = dbTableExists('inventory_adjustments');
$recentAdjustments = [];
$locations = [];
$lowStockProducts = \DB::fetchAll('SELECT id,name,stock,moq FROM products WHERE status="active" ORDER BY stock ASC LIMIT 12');
if ($hasInventory) {
    $recentAdjustments = \DB::fetchAll(
        'SELECT a.*, p.name AS product_name, u.name AS user_name, l.name AS location_name
         FROM inventory_adjustments a
         LEFT JOIN products p ON p.id=a.product_id
         LEFT JOIN users u ON u.id=a.user_id
         LEFT JOIN inventory_locations l ON l.id=a.location_id
         ORDER BY a.created_at DESC LIMIT 12'
    );
    $locations = \DB::fetchAll('SELECT * FROM inventory_locations ORDER BY name ASC');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Inventory — IQP Farms</title>
  <meta name="description" content="Inventory management for stock, adjustments, and location tracking." />
  <style>
    body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#08110b;color:#e3fcec;}
    .page-wrap{max-width:1380px;margin:0 auto;padding:28px 18px 60px;}
    .section-header{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:24px;}
    .section-header h1{margin:0;font-size:32px;color:#d1fae5;}
    .section-header p{margin:0;color:#86efac;max-width:760px;}
    .card{background:#06130c;border:1px solid #16442e;border-radius:18px;padding:22px;margin-bottom:20px;}
    table{width:100%;border-collapse:collapse;}
    th,td{padding:14px 12px;border-bottom:1px solid #0b1d14;font-size:13px;}
    th{color:#86efac;text-align:left;font-weight:700;}
    tr:hover td{background:rgba(34,197,94,0.06);}
    .stock-low{color:#fbbf24;font-weight:700;}
    .stock-ok{color:#86efac;}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 16px;border-radius:12px;background:#16a34a;color:#fff;font-weight:700;font-size:13px;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px}
    .form-label{display:block;color:#86efac;font-size:13px;margin-bottom:6px}
    .form-input{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #16442e;background:#06130c;color:#e3fcec;font-size:13px}
    .form-input:focus{outline:none;border-color:#22c55e}
    .form-large{grid-column:1/-1}
    .form-card{margin-bottom:24px}
    .alert{padding:16px;border-radius:16px;background:#10221a;border:1px solid #16442e;color:#c7f9d1;margin-bottom:20px;}
    @media(max-width:900px){.section-header{align-items:flex-start;}.form-grid{grid-template-columns:1fr}}
  
/* ── responsive fit v2 (surgical: desktop untouched) ── */
img{max-width:100%;height:auto}
@media(max-width:900px){
  body{padding:12px}
  table{display:block;width:100%;overflow-x:auto;white-space:nowrap;-webkit-overflow-scrolling:touch}
  [class*="grid"]{grid-template-columns:1fr!important}
  h1{font-size:20px!important}h2{font-size:17px!important}
}
@media(max-width:560px){
  input,select,textarea,button{max-width:100%}
}
</style>
</head>
<body>
<?php include __DIR__ . '/../partials/header.php'; ?>
<main class="page-wrap">
  <div class="section-header">
    <div>
      <h1>Inventory Control</h1>
      <p>Monitor stock levels, audit adjustments, and keep your product catalog ready for order fulfillment.</p>
    </div>
    <a href="business.php" class="btn">Back to Business OS</a>
  </div>

  <div class="card">
    <h2>Low Stock Products</h2>
    <table>
      <thead><tr><th>Product</th><th>Stock</th><th>MOQ</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (empty($lowStockProducts)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No tracked inventory items.</td></tr>
        <?php else: ?>
          <?php foreach ($lowStockProducts as $product): ?>
          <tr>
            <td><?= h($product['name']) ?></td>
            <td><?= h((string)$product['stock']) ?></td>
            <td><?= h((string)$product['moq']) ?></td>
            <td class="<?= $product['stock'] <= $product['moq'] ? 'stock-low' : 'stock-ok' ?>"><?= $product['stock'] <= $product['moq'] ? 'Reorder needed' : 'Healthy' ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($hasInventory): ?>
  <div class="card form-card">
    <h2>Record Inventory Adjustment</h2>
    <form method="POST" action="/actions/process.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_inventory_adjustment" />
      <div class="form-grid">
        <div>
          <label class="form-label" for="product_id">Product</label>
          <select class="form-input" id="product_id" name="product_id">
            <option value="">Select product</option>
            <?php foreach ($lowStockProducts as $product): ?>
              <option value="<?= h((string)$product['id']) ?>"><?= h($product['name']) ?> (<?= h((string)$product['stock']) ?> in stock)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label" for="change_qty">Adjustment Qty</label>
          <input class="form-input" id="change_qty" type="number" name="change_qty" value="0" />
        </div>
        <div>
          <label class="form-label" for="location_id">Location</label>
          <select class="form-input" id="location_id" name="location_id">
            <option value="">Default location</option>
            <?php foreach ($locations as $location): ?>
              <option value="<?= h((string)$location['id']) ?>"><?= h($location['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="form-label" for="reason">Reason</label>
          <input class="form-input" id="reason" type="text" name="reason" placeholder="Stock count, received goods, adjustment" />
        </div>
        <div class="form-large">
          <label class="form-label" for="notes">Notes</label>
          <textarea class="form-input" id="notes" name="notes" rows="3" placeholder="Optional notes"></textarea>
        </div>
      </div>
      <button type="submit" class="btn">Save Adjustment</button>
    </form>
  </div>
  
  <div class="card">
    <h2>Recent Inventory Adjustments</h2>
    <table>
      <thead><tr><th>Product</th><th>Change</th><th>Location</th><th>User</th><th>When</th></tr></thead>
      <tbody>
        <?php if (empty($recentAdjustments)): ?>
          <tr><td colspan="5" style="color:#6b7280;">No inventory adjustments recorded yet.</td></tr>
        <?php else: ?>
          <?php foreach ($recentAdjustments as $adjust): ?>
          <tr>
            <td><?= h($adjust['product_name'] ?? 'Unknown') ?></td>
            <td><?= h((string)$adjust['change_qty']) ?></td>
            <td><?= h($adjust['location_name'] ?? 'N/A') ?></td>
            <td><?= h($adjust['user_name'] ?? 'System') ?></td>
            <td><?= h(date('d M Y H:i', strtotime($adjust['created_at']))) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h2>Inventory Locations</h2>
    <table>
      <thead><tr><th>Name</th><th>Manager</th><th>Created</th></tr></thead>
      <tbody>
            <?php if (empty($locations)): ?>
          <tr><td colspan="3" style="color:#6b7280;">No inventory locations have been configured.</td></tr>
        <?php else: ?>
          <?php foreach ($locations as $location): ?>
          <tr>
            <td><?= h($location['name']) ?></td>
            <?php
              $managerName = 'Unassigned';
              if (!empty($location['manager_id'])) {
                  $managerRow = \DB::fetch('SELECT name FROM users WHERE id=?', [$location['manager_id']]);
                  $managerName = $managerRow['name'] ?? 'Unassigned';
              }
            ?>
            <td><?= h($managerName) ?></td>
            <td><?= h(date('d M Y', strtotime($location['created_at']))) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="alert">
    Inventory modules are not yet available. Import the latest <code>database/schema.sql</code> to create inventory adjustment and location tables.
  </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
