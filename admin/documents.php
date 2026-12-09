<?php
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin('/admin/login.php');

$hasDocuments = dbTableExists('documents');
$searchQuery = sanitize($_GET['q'] ?? '');
$typeFilter = sanitize($_GET['type'] ?? 'all');
$validTypes = ['all','sop','policy','contract','certificate','invoice','other'];
if (!in_array($typeFilter, $validTypes, true)) {
    $typeFilter = 'all';
}
$documents = [];
$documentTotals = [
    'sop' => 0,
    'policy' => 0,
    'contract' => 0,
    'certificate' => 0,
    'invoice' => 0,
    'other' => 0,
];
if ($hasDocuments) {
    $totals = \DB::fetchAll('SELECT type, COUNT(*) AS n FROM documents GROUP BY type');
    foreach ($totals as $row) {
        $key = $row['type'] ?? 'other';
        $documentTotals[$key] = isset($documentTotals[$key]) ? (int)$row['n'] : (int)$row['n'];
    }

    $baseSql = 'SELECT d.*, u.name AS uploaded_by_name
     FROM documents d
     LEFT JOIN users u ON u.id = d.user_id';
    $conditions = [];
    $params = [];
    if ($typeFilter !== 'all') {
        $conditions[] = 'd.type = ?';
        $params[] = $typeFilter;
    }
    if ($searchQuery !== '') {
        $conditions[] = '(d.title LIKE ? OR d.reference LIKE ? OR d.description LIKE ? OR d.filename LIKE ? OR u.name LIKE ?)';
        $like = '%' . str_replace(['%','_'], ['\%','\_'], $searchQuery) . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (!empty($conditions)) {
        $baseSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $baseSql .= ' ORDER BY d.uploaded_at DESC';
    $documents = \DB::fetchAll($baseSql, $params);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Documents — IQP Farms</title>
  <meta name="description" content="Document management for SOPs, policies, contracts, certificates, and invoices." />
  <link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
    body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#F3F5F1;color:#0D4D2C;}
    .page-wrap{max-width:1380px;margin:0 auto;padding:28px 18px 60px;}
    .section-header{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:24px;}
    .section-header h1{margin:0;font-size:32px;color:#1B1D1A;}
    .section-header p{margin:0;color:#0D4D2C;max-width:760px;}
    .card{background:#F3F5F1;border:1px solid #12633A;border-radius:18px;padding:22px;margin-bottom:20px;}
    .card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;}
    .stat-value{font-size:32px;font-weight:800;color:#12633A;}
    .stat-label{margin-top:8px;font-size:13px;color:#0D4D2C;text-transform:uppercase;letter-spacing:1px;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px;}
    .form-label{display:block;color:#0D4D2C;font-size:13px;margin-bottom:6px;}
    .form-input{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C;font-size:13px;}
    .select{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C;font-size:13px;}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 18px;border-radius:14px;background:#12633A;color:#fff;font-weight:700;font-size:14px;border:none;cursor:pointer;text-decoration:none;}
    .btn-secondary{background:#E2E6DF;color:#0D4D2C;}
    table{width:100%;border-collapse:collapse;margin-top:20px;}
    th,td{padding:14px 12px;border-bottom:1px solid #E2E6DF;font-size:13px;}
    th{color:#0D4D2C;text-align:left;font-weight:700;}
    tr:hover td{background:rgba(18,99,58,0.06);}
    .alert{padding:18px;border-radius:16px;background:#E2E6DF;border:1px solid #12633A;color:#0D4D2C;margin-bottom:20px;}
    @media(max-width:900px){.section-header{align-items:flex-start;}.form-grid{grid-template-columns:1fr;}}
  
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
      <h1>Document Management</h1>
      <p>Store SOPs, policies, contracts, certificates, and invoices in a secure company document repository.</p>
    </div>
    <a href="business.php" class="btn">Back to Business OS</a>
  </div>

  <?php if (!$hasDocuments): ?>
    <div class="alert">Document management is not yet available. Import the latest database schema to enable document storage.</div>
  <?php endif; ?>

  <div class="card-grid">
    <?php foreach ($documentTotals as $type => $count): ?>
      <div class="card">
        <div class="stat-value"><?= h((string)$count) ?></div>
        <div class="stat-label"><?= h(ucfirst(str_replace('_', ' ', $type))) ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Search & Filter Documents</h2>
    <form method="GET" action="documents.php" style="display:grid;grid-template-columns:1fr 1fr auto;gap:16px;align-items:end;">
      <div>
        <label class="form-label">Search by title, reference, description, file name or uploader</label>
        <input aria-label="Search by title, reference, description, file name or uploader" class="form-input" type="text" name="q" value="<?= h($searchQuery) ?>" placeholder="Search documents..." />
      </div>
      <div>
        <label class="form-label">Type</label>
        <select aria-label="Type" class="select" name="type">
          <?php foreach ($validTypes as $type): ?>
            <option value="<?= h($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>><?= h(ucfirst($type)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="display:grid;gap:10px;">
        <button type="submit" class="btn">Apply filter</button>
        <?php if ($searchQuery || $typeFilter !== 'all'): ?>
          <a class="btn btn-secondary" href="documents.php">Reset</a>
        <?php endif; ?>
      </div>
    </form>
    <?php if ($searchQuery || $typeFilter !== 'all'): ?>
      <p style="margin-top:12px;color:#0D4D2C;">Showing <?= h((string)count($documents)) ?> document<?= count($documents) === 1 ? '' : 's' ?><?= $typeFilter !== 'all' ? ' of type '.h($typeFilter) : '' ?><?= $searchQuery ? ' matching "'.h($searchQuery).'"' : '' ?>.</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Upload Document</h2>
    <form method="POST" action="/actions/process.php" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="upload_document" />
      <div class="form-grid">
        <label>
          <span class="form-label">Document type</span>
          <select class="select" name="doc_type" aria-label="Document type" required>
            <option value="sop">SOP</option>
            <option value="policy">Policy</option>
            <option value="contract">Contract</option>
            <option value="certificate">Certificate</option>
            <option value="invoice">Invoice</option>
            <option value="other">Other</option>
          </select>
        </label>
        <label>
          <span class="form-label">Title</span>
          <input class="form-input" type="text" name="title" required placeholder="Document title" />
        </label>
        <label>
          <span class="form-label">Reference</span>
          <input class="form-input" type="text" name="reference" placeholder="Invoice #, contract ref, policy code" />
        </label>
        <label>
          <span class="form-label">Expiration date</span>
          <input class="form-input" type="date" name="expires_at" />
        </label>
        <label class="form-grid" style="grid-column:1/-1;">
          <span class="form-label">Description</span>
          <textarea class="form-input" name="description" rows="3" placeholder="Optional notes about this document"></textarea>
        </label>
        <label class="form-grid" style="grid-column:1/-1;">
          <span class="form-label">Choose file</span>
          <input class="form-input" type="file" name="document" accept="application/pdf,image/*,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/plain" required />
        </label>
      </div>
      <button type="submit" class="btn">Upload Document</button>
    </form>
  </div>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Uploaded Documents</h2>
    <table>
      <thead>
        <tr><th>Title</th><th>Type</th><th>Reference</th><th>Uploaded by</th><th>Expires</th><th>File</th></tr>
      </thead>
      <tbody>
        <?php if (empty($documents)): ?>
          <tr><td colspan="6" style="color:#5E655C;">No documents have been uploaded yet.</td></tr>
        <?php else: foreach ($documents as $doc): ?>
          <tr>
            <td><?= h($doc['title']) ?></td>
            <td><?= h(ucfirst($doc['type'])) ?></td>
            <td><?= h($doc['reference'] ?? '-') ?></td>
            <td><?= h($doc['uploaded_by_name'] ?? 'System') ?></td>
            <td><?= h($doc['expires_at'] ?? '-') ?></td>
            <td><a class="btn btn-secondary" href="<?= h($doc['filepath']) ?>" target="_blank">Download</a></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
