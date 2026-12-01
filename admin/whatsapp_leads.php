<?php
require_once __DIR__ . '/../config/helpers.php';

requireAdmin('/admin/login.php');

$leads = [];
if (dbTableExists('whatsapp_leads')) {
    $leads = \DB::fetchAll('SELECT id,phone,name,product_id,product_name,message,page_url,created_by,created_at FROM whatsapp_leads ORDER BY created_at DESC');
} else {
    $file = __DIR__ . '/../logs/whatsapp_leads.jsonl';
    if (file_exists($file)) {
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $ln) {
            $row = json_decode($ln, true);
            if ($row) $leads[] = $row;
        }
        usort($leads, static fn ($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));
    }
}

if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="whatsapp_leads_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['phone','name','product_id','product_name','message','page_url','created_by','created_at']);
    foreach ($leads as $r) {
        fputcsv($out, [
            $r['phone'] ?? null,
            $r['name'] ?? null,
            $r['product_id'] ?? null,
            $r['product_name'] ?? null,
            $r['message'] ?? null,
            $r['page_url'] ?? null,
            $r['created_by'] ?? null,
            $r['created_at'] ?? null,
        ]);
    }
    fclose($out);
    exit;
}

?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>WhatsApp Leads — Admin</title>
  <link rel="stylesheet" href="<?= asset_url('../assets/css/main.min.css') ?>">
  <link rel="stylesheet" href="<?= asset_url('../assets/css/admin-ui.css') ?>">
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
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
<body class="admin-module">
<?php include __DIR__ . '/partials/top.php'; ?>
<?php include __DIR__ . '/../partials/header.php'; ?>
<?php include __DIR__ . '/../partials/flash.php'; ?>
<main id="main" class="page-wrap">
  <div class="section-header">
    <div>
      <h1>WhatsApp Leads</h1>
      <p>Inbound leads captured from WhatsApp and product inquiry flows.</p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a href="/admin/" class="btn btn-secondary btn-sm">← Admin Dashboard</a>
      <a href="/admin/whatsapp_leads.php?download=csv" class="btn btn-green btn-sm">Download CSV</a>
    </div>
  </div>

  <div class="card list-card">
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Phone</th><th>Name</th><th>Product</th><th>Message</th><th>Page</th><th>Created</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($leads)): ?>
            <tr><td colspan="6"><div class="empty-state"><p class="empty-state__title">No leads yet</p><p class="empty-state__text">WhatsApp inquiry leads will appear here when captured.</p></div></td></tr>
          <?php else: foreach ($leads as $r): ?>
            <tr>
              <td><?= h($r['phone'] ?? '') ?></td>
              <td><?= h($r['name'] ?? '') ?></td>
              <td><?= h($r['product_name'] ?? ($r['product_id'] ?? '')) ?></td>
              <td><?= h($r['message'] ?? '') ?></td>
              <td><?= h($r['page_url'] ?? '') ?></td>
              <td><?= h($r['created_at'] ?? '') ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</main>
</body>
</html>
