<?php
// Admin section: inventory (included by admin/index.php; shares its variables)
      $lowStock = \DB::fetchAll('SELECT id,name,stock,moq,status FROM products WHERE status="active" ORDER BY stock ASC LIMIT 12');
      $inventoryEnabled = dbTableExists('inventory_adjustments') || dbTableExists('inventory_locations');
      $locationCount = dbTableExists('inventory_locations') ? \DB::fetch('SELECT COUNT(*) AS n FROM inventory_locations')['n'] ?? 0 : 0;
      $recentAdjustments = $inventoryEnabled ? \DB::fetchAll(
        'SELECT a.*, p.name AS product_name, u.name AS user_name, l.name AS location_name
         FROM inventory_adjustments a
         LEFT JOIN products p ON p.id=a.product_id
         LEFT JOIN users u ON u.id=a.user_id
         LEFT JOIN inventory_locations l ON l.id=a.location_id
         ORDER BY a.created_at DESC LIMIT 12'
      ) : [];
    ?>
    <div class="page-title">🏭 Inventory</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= count($lowStock) ?></div><div class="stat-lbl">Low stock items</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$locationCount) ?></div><div class="stat-lbl">Locations</div></div>
      <div class="stat-card"><div class="stat-val"><?= $inventoryEnabled ? 'Enabled' : 'Unavailable' ?></div><div class="stat-lbl">Inventory module</div></div>
    </div>
    <?php if ($inventoryEnabled): ?>
    <div class="card" style="margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#1B1D1A">Low Stock Products</span><a href="../admin/inventory.php" class="btn btn-blue btn-sm">Open Inventory</a></div>
      <table>
        <thead><tr><th>Product</th><th>Stock</th><th>MOQ</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (empty($lowStock)): ?>
            <tr><td colspan="4" style="color:#5E655C">No low stock products found.</td></tr>
          <?php else: foreach ($lowStock as $item): ?>
            <tr>
              <td><?= h($item['name']) ?></td>
              <td><?= h((string)$item['stock']) ?></td>
              <td><?= h((string)$item['moq']) ?></td>
              <td><span class="badge <?= $item['stock'] <= $item['moq'] ? 'badge-red' : 'badge-green' ?>"><?= $item['stock'] <= $item['moq'] ? 'Reorder needed' : 'Healthy' ?></span></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#1B1D1A">Recent Inventory Adjustments</span><span class="badge badge-gray">Latest 12</span></div>
      <table>
        <thead><tr><th>Product</th><th>Change</th><th>Location</th><th>User</th><th>When</th></tr></thead>
        <tbody>
          <?php if (empty($recentAdjustments)): ?>
            <tr><td colspan="5" style="color:#5E655C">No inventory adjustments recorded.</td></tr>
          <?php else: foreach ($recentAdjustments as $adj): ?>
            <tr>
              <td><?= h($adj['product_name'] ?? 'Unknown') ?></td>
              <td><?= h((string)$adj['change_qty']) ?></td>
              <td><?= h($adj['location_name'] ?? 'N/A') ?></td>
              <td><?= h($adj['user_name'] ?? 'System') ?></td>
              <td><?= h(date('d M Y H:i', strtotime($adj['created_at']))) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="flash flash-error">Inventory modules are unavailable. Import the latest schema to enable inventory adjustments and locations.</div>
    <?php endif; ?>

    <?php
