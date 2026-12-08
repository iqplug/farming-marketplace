<?php
require_once __DIR__ . '/../config/helpers.php';
requireAdmin('/admin/login.php');

$hasKpi = dbTableExists('kpi_metrics');
$metrics = [];
if ($hasKpi) {
    $metrics = \DB::fetchAll('SELECT metric_key, metric_name, value_decimal, value_text, target_decimal, period, created_at FROM kpi_metrics ORDER BY created_at DESC LIMIT 20');
}

$avgOrderValue = \DB::fetch('SELECT CASE WHEN COUNT(*) = 0 THEN 0 ELSE SUM(total) / COUNT(*) END AS value FROM orders')['value'] ?? 0;
$lowStockRatio = \DB::fetch('SELECT COUNT(*) AS low, (SELECT COUNT(*) FROM products WHERE status="active") AS total FROM products WHERE status="active" AND stock <= GREATEST(moq, 10)')['low'] ?? 0;
$totalProducts = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status="active"')['n'] ?? 0;
$lowStockPct = $totalProducts > 0 ? round(($lowStockRatio / $totalProducts) * 100, 1) : 0;
$onTimeShipments = dbTableExists('ops_shipments') ? \DB::fetch('SELECT SUM(status IN ("delivered","partial_release","released")) AS done, COUNT(*) AS total FROM ops_shipments')['done'] ?? 0 : 0;
$shipmentTotal = dbTableExists('ops_shipments') ? \DB::fetch('SELECT COUNT(*) AS n FROM ops_shipments')['n'] ?? 0 : 0;
$shipmentPct = $shipmentTotal > 0 ? round(($onTimeShipments / $shipmentTotal) * 100, 1) : 0;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>KPI Pulse — IQP Farms</title>
  <meta name="description" content="KPI dashboard for business metrics and performance tracking." />
  <link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
    body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#F3F5F1;color:#0D4D2C;}
    .page-wrap{max-width:1380px;margin:0 auto;padding:28px 18px 60px;}
    .section-header{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:24px;}
    .section-header h1{margin:0;font-size:32px;color:#1B1D1A;}
    .section-header p{margin:0;color:#0D4D2C;max-width:760px;}
    .card{background:#F3F5F1;border:1px solid #12633A;border-radius:18px;padding:22px;margin-bottom:20px;}
    .card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:24px;}
    .metric-label{font-size:13px;color:#0D4D2C;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px;}
    .metric-value{font-size:36px;font-weight:800;color:#12633A;}
    .progress-bar{height:18px;border-radius:999px;background:#E2E6DF;overflow:hidden;margin-top:10px;}
    .progress-fill{height:100%;background:linear-gradient(90deg,#12633A,#12633A);}
    table{width:100%;border-collapse:collapse;}
    th,td{padding:14px 12px;border-bottom:1px solid #E2E6DF;font-size:13px;}
    th{color:#0D4D2C;text-align:left;font-weight:700;}
    tr:hover td{background:rgba(18,99,58,0.06);}
    .alert{padding:16px;border-radius:16px;background:#E2E6DF;border:1px solid #12633A;color:#0D4D2C;margin-bottom:20px;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px}
    .form-label{display:block;color:#0D4D2C;font-size:13px;margin-bottom:6px}
    .form-input{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C;font-size:13px}
    .form-input:focus{outline:none;border-color:#12633A}
    .form-large{grid-column:1/-1}
    .form-card{margin-bottom:24px}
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
<?php include __DIR__ . '/partials/top.php'; ?>
<?php include __DIR__ . '/../partials/header.php'; ?>
<main class="page-wrap">
  <div class="section-header">
    <div>
      <h1>KPI Pulse</h1>
      <p>Measure performance across revenue, inventory health, fulfilment, and operating metrics.</p>
    </div>
    <a href="business.php" class="btn" style="display:inline-flex;align-items:center;justify-content:center;padding:10px 16px;border-radius:12px;background:#12633A;color:#fff;font-weight:700;font-size:13px;">Back to Business OS</a>
  </div>

  <div class="card-grid">
    <div class="card">
      <div class="metric-label">Average Order Value</div>
      <div class="metric-value"><?= fmt((float)$avgOrderValue) ?></div>
    </div>
    <div class="card">
      <div class="metric-label">Low Stock Rate</div>
      <div class="metric-value"><?= h((string)$lowStockPct) ?>%</div>
      <div class="progress-bar"><div class="progress-fill" style="width:<?= min(100, max(0, $lowStockPct)) ?>%"></div></div>
    </div>
    <div class="card">
      <div class="metric-label">On-Time Shipment Rate</div>
      <div class="metric-value"><?= h((string)$shipmentPct) ?>%</div>
      <div class="progress-bar"><div class="progress-fill" style="width:<?= min(100, max(0, $shipmentPct)) ?>%"></div></div>
    </div>
  </div>

  <?php if ($hasKpi): ?>
  <div class="card form-card">
    <h2>Add KPI Metric</h2>
    <form method="POST" action="/actions/process.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_kpi_metric" />
      <div class="form-grid">
        <div>
          <label class="form-label" for="metric_key">Metric Key</label>
          <input class="form-input" id="metric_key" name="metric_key" type="text" placeholder="average_order_value" />
        </div>
        <div>
          <label class="form-label" for="metric_name">Metric Name</label>
          <input class="form-input" id="metric_name" name="metric_name" type="text" placeholder="Average Order Value" />
        </div>
        <div>
          <label class="form-label" for="value_decimal">Value</label>
          <input class="form-input" id="value_decimal" name="value_decimal" type="number" step="0.01" placeholder="0.00" />
        </div>
        <div>
          <label class="form-label" for="target_decimal">Target</label>
          <input class="form-input" id="target_decimal" name="target_decimal" type="number" step="0.01" placeholder="Target value" />
        </div>
        <div>
          <label class="form-label" for="period">Period</label>
          <input class="form-input" id="period" name="period" type="text" placeholder="Q1 2026" />
        </div>
        <div class="form-large">
          <label class="form-label" for="value_text">Value Text</label>
          <input class="form-input" id="value_text" name="value_text" type="text" placeholder="72% on time" />
        </div>
      </div>
      <button type="submit" class="btn">Save KPI</button>
    </form>
  </div>
  <div class="card">
    <h2>Recorded KPIs</h2>
    <table>
      <thead><tr><th>Metric</th><th>Value</th><th>Target</th><th>Period</th><th>Updated</th></tr></thead>
      <tbody>
        <?php if (empty($metrics)): ?>
          <tr><td colspan="5" style="color:#5E655C;">No KPI data has been recorded yet.</td></tr>
        <?php else: foreach ($metrics as $metric): ?>
          <tr>
            <td><?= h($metric['metric_name']) ?></td>
            <td><?= $metric['value_text'] ? h($metric['value_text']) : fmt((float)$metric['value_decimal']) ?></td>
            <td><?= $metric['target_decimal'] !== null ? fmt((float)$metric['target_decimal']) : '-' ?></td>
            <td><?= h($metric['period'] ?? 'current') ?></td>
            <td><?= h(date('d M Y', strtotime($metric['created_at']))) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="alert">KPI tracking is not yet enabled. Import the latest <code>database/schema.sql</code> to create KPI metric storage.</div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
