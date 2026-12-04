<?php
// Admin section: kpi (included by admin/index.php; shares its variables)
      $hasKpi = dbTableExists('kpi_metrics');
      $avgOrderValue = \DB::fetch('SELECT CASE WHEN COUNT(*) = 0 THEN 0 ELSE SUM(total) / COUNT(*) END AS value FROM orders')['value'] ?? 0;
      $lowStockRatio = \DB::fetch('SELECT COUNT(*) AS low, (SELECT COUNT(*) FROM products WHERE status="active") AS total FROM products WHERE status="active" AND stock <= GREATEST(moq, 10)')['low'] ?? 0;
      $totalProducts = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status="active"')['n'] ?? 0;
      $lowStockPct = $totalProducts > 0 ? round(($lowStockRatio / $totalProducts) * 100, 1) : 0;
      $onTimeShipments = dbTableExists('ops_shipments') ? \DB::fetch('SELECT SUM(status IN ("delivered","partial_release","released")) AS done, COUNT(*) AS total FROM ops_shipments')['done'] ?? 0 : 0;
      $shipmentTotal = dbTableExists('ops_shipments') ? \DB::fetch('SELECT COUNT(*) AS n FROM ops_shipments')['n'] ?? 0 : 0;
      $shipmentPct = $shipmentTotal > 0 ? round(($onTimeShipments / $shipmentTotal) * 100, 1) : 0;
      $metrics = $hasKpi ? \DB::fetchAll('SELECT metric_key,metric_name,value_decimal,value_text,target_decimal,period,created_at FROM kpi_metrics ORDER BY created_at DESC LIMIT 20') : [];
    ?>
    <div class="page-title">📈 KPI</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$avgOrderValue) ?></div><div class="stat-lbl">Avg order value</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$lowStockPct) ?>%</div><div class="stat-lbl">Low stock rate</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$shipmentPct) ?>%</div><div class="stat-lbl">On-time shipments</div></div>
      <div class="stat-card"><div class="stat-val"><?= $hasKpi ? 'Enabled' : 'Unavailable' ?></div><div class="stat-lbl">KPI module</div></div>
    </div>
    <?php if ($hasKpi): ?>
    <div class="card" style="overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#1B1D1A">KPI Metrics</span><a href="../admin/kpi.php" class="btn btn-blue btn-sm">Open KPI Pulse</a></div>
      <table>
        <thead><tr><th>Metric</th><th>Value</th><th>Target</th><th>Period</th><th>Recorded</th></tr></thead>
        <tbody>
          <?php if (empty($metrics)): ?>
            <tr><td colspan="5" style="color:#5E655C">No KPI metrics recorded yet.</td></tr>
          <?php else: foreach ($metrics as $metric): ?>
            <tr>
              <td><?= h($metric['metric_name']) ?></td>
              <td><?= h($metric['value_text'] ?: fmt((float)$metric['value_decimal'])) ?></td>
              <td><?= $metric['target_decimal'] !== null ? h(fmt((float)$metric['target_decimal'])) : '-' ?></td>
              <td><?= h($metric['period'] ?: 'current') ?></td>
              <td><?= h(date('d M Y', strtotime($metric['created_at']))) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="flash flash-error">KPI tracking is unavailable. Import the latest schema to enable KPI metrics.</div>
    <?php endif; ?>

    <?php
