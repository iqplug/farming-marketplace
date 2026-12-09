<?php
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin('/admin/login.php');

$hasSop = dbTableExists('sop_documents');
$sopCategories = ['Crop Production','Livestock','Inventory','Export','Procurement','Staff','Finance','Marketplace Operations'];
$searchQuery = sanitize($_GET['q'] ?? '');
$categoryFilter = sanitize($_GET['category'] ?? 'all');
$validCategories = array_merge(['all'], $sopCategories);
if (!in_array($categoryFilter, $validCategories, true)) {
    $categoryFilter = 'all';
}

$sops = [];
$versionMap = [];
$selectedSop = null;
$selectedVersions = [];

if ($hasSop) {
    $baseSql = 'SELECT s.*, u.name AS creator_name, a.name AS approver_name
     FROM sop_documents s
     LEFT JOIN users u ON u.id=s.creator_id
     LEFT JOIN users a ON a.id=s.approved_by';
    $conditions = [];
    $params = [];
    if ($categoryFilter !== 'all') {
        $conditions[] = 's.category = ?';
        $params[] = $categoryFilter;
    }
    if ($searchQuery !== '') {
        $conditions[] = '(s.title LIKE ? OR s.summary LIKE ? OR s.version LIKE ?)';
        $like = '%' . str_replace(['%','_'], ['\%','\_'], $searchQuery) . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    if (!empty($conditions)) {
        $baseSql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $baseSql .= ' ORDER BY FIELD(s.status, "pending_approval", "approved", "draft"), s.updated_at DESC';
    $sops = \DB::fetchAll($baseSql, $params);

    $sopIds = array_column($sops, 'id');
    if (!empty($sopIds) && dbTableExists('sop_versions')) {
        $placeholders = implode(',', array_fill(0, count($sopIds), '?'));
        $versions = \DB::fetchAll("SELECT * FROM sop_versions WHERE sop_id IN ($placeholders) ORDER BY sop_id, uploaded_at DESC", $sopIds);
        foreach ($versions as $ver) {
            $versionMap[$ver['sop_id']][] = $ver;
        }
    }
}

$selectedSopId = (int)($_GET['selected_sop'] ?? 0);
if ($selectedSopId > 0 && $hasSop && dbTableExists('sop_versions')) {
    $selectedSop = \DB::fetch(
        'SELECT s.*, u.name AS creator_name, a.name AS approver_name
         FROM sop_documents s
         LEFT JOIN users u ON u.id=s.creator_id
         LEFT JOIN users a ON a.id=s.approved_by
         WHERE s.id = ?',
        [$selectedSopId]
    );
    if ($selectedSop) {
        $selectedVersions = \DB::fetchAll('SELECT * FROM sop_versions WHERE sop_id = ? ORDER BY uploaded_at DESC', [$selectedSopId]);
        $selectedActivity = \DB::fetchAll(
            'SELECT al.*, u.name AS actor_name
             FROM activity_log al
             LEFT JOIN users u ON u.id = al.user_id
             WHERE al.action IN ("upload_sop_version","approve_sop","create_sop")
               AND al.detail LIKE ?
             ORDER BY al.created_at DESC
             LIMIT 12',
            ["%SOP #$selectedSopId%"]
        );
    }
}

$trainingRecords = $hasSop && dbTableExists('sop_training_records') ? \DB::fetchAll(
    'SELECT t.*, u.name AS trainee_name, s.title AS sop_title
     FROM sop_training_records t
     LEFT JOIN users u ON u.id=t.user_id
     LEFT JOIN sop_documents s ON s.id=t.sop_id
     ORDER BY t.trained_at DESC LIMIT 12'
) : [];

$complianceAudits = $hasSop && dbTableExists('sop_compliance_audits') ? \DB::fetchAll(
    'SELECT c.*, u.name AS auditor_name, s.title AS sop_title
     FROM sop_compliance_audits c
     LEFT JOIN users u ON u.id=c.auditor_id
     LEFT JOIN sop_documents s ON s.id=c.sop_id
     ORDER BY c.audit_date DESC LIMIT 12'
) : [];

$pendingApprovals = array_filter($sops, fn($s) => $s['status'] === 'pending_approval');

function sopStatusClass(string $status): string {
    return match ($status) {
        'approved' => 'status-ok',
        'pending_approval' => 'status-pending',
        'draft' => 'status-draft',
        default => 'status-missing',
    };
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>SOP Library — IQP Farms</title>
  <meta name="description" content="Standard Operating Procedure library for agriculture, inventory, export, procurement, staff, finance and marketplace operations." />
  <link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
    body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#F3F5F1;color:#0D4D2C;}
    .page-wrap{max-width:1380px;margin:0 auto;padding:28px 18px 60px;}
    .section-header{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:24px;}
    .section-header h1{margin:0;font-size:32px;color:#1B1D1A;}
    .section-header p{margin:0;color:#0D4D2C;max-width:760px;}
    .card{background:#F3F5F1;border:1px solid #12633A;border-radius:18px;padding:22px;margin-bottom:20px;}
    .card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;}
    .badge{display:inline-flex;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;}
    .status-ok{background:#E2E6DF;color:#0D4D2C;}
    .status-pending{background:#FFF4D6;color:#7A5A00;}
    .status-draft{background:#E7F0FA;color:#1F5FA8;}
    .status-missing{background:#E2E6DF;color:#0D4D2C;}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 18px;border-radius:14px;background:#12633A;color:#fff;font-weight:700;font-size:14px;border:none;cursor:pointer;text-decoration:none;}
    .btn-secondary{background:#E2E6DF;color:#0D4D2C;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px;}
    .form-label{display:block;color:#0D4D2C;font-size:13px;margin-bottom:6px;}
    .form-input{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C;font-size:13px;}
    .select{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C;font-size:13px;}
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
      <h1>SOP Library</h1>
      <p>Create, version, approve and track training and compliance for standard operating procedures.</p>
    </div>
    <a href="business.php" class="btn">Back to Business OS</a>
  </div>

  <?php if (!$hasSop): ?>
    <div class="alert">SOP Library is not available. Import the latest schema.sql to enable SOP engine features.</div>
  <?php endif; ?>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Search & Filter SOPs</h2>
    <form method="GET" action="sop-library.php" style="display:grid;grid-template-columns:1fr 1fr auto;gap:16px;align-items:end;">
      <div>
        <label class="form-label">Search by title, version or summary</label>
        <input aria-label="Search by title, version or summary" class="form-input" type="text" name="q" value="<?= h($searchQuery) ?>" placeholder="Search SOPs..." />
      </div>
      <div>
        <label class="form-label">Category</label>
        <select aria-label="Category" class="select" name="category">
          <option value="all">All categories</option>
          <?php foreach ($sopCategories as $cat): ?>
            <option value="<?= h($cat) ?>" <?= $categoryFilter === $cat ? 'selected' : '' ?>><?= h($cat) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div style="display:grid;gap:10px;">
        <button class="btn" type="submit">Apply filter</button>
        <?php if ($searchQuery || $categoryFilter !== 'all'): ?>
          <a class="btn btn-secondary" href="sop-library.php">Reset</a>
        <?php endif; ?>
      </div>
    </form>
    <?php if ($searchQuery || $categoryFilter !== 'all'): ?>
      <p style="margin-top:12px;color:#0D4D2C;">Showing <?= h((string)count($sops)) ?> SOP<?= count($sops) === 1 ? '' : 's' ?><?= $categoryFilter !== 'all' ? ' in '.h($categoryFilter) : '' ?><?= $searchQuery ? ' matching "'.h($searchQuery).'"' : '' ?>.</p>
    <?php endif; ?>
  </div>

  <div class="card-grid">
    <div class="card">
      <div style="font-size:28px;font-weight:800;color:#12633A;"><?= h((string)count($sops)) ?></div>
      <div class="badge status-ok">SOPs</div>
    </div>
    <div class="card">
      <div style="font-size:28px;font-weight:800;color:#12633A;"><?= h((string)count($pendingApprovals)) ?></div>
      <div class="badge status-pending">Pending approval</div>
    </div>
    <div class="card">
      <div style="font-size:28px;font-weight:800;color:#12633A;"><?= h((string)count($trainingRecords)) ?></div>
      <div class="badge status-ok">Training records</div>
    </div>
    <div class="card">
      <div style="font-size:28px;font-weight:800;color:#12633A;"><?= h((string)count($complianceAudits)) ?></div>
      <div class="badge status-ok">Compliance audits</div>
    </div>
  </div>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Create New SOP</h2>
    <form method="POST" action="/actions/process.php" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_sop" />
      <div class="form-grid">
        <label>
          <span class="form-label">Category</span>
          <select class="select" name="category" aria-label="Category" required>
            <option value="">Select category</option>
            <?php foreach ($sopCategories as $cat): ?>
              <option value="<?= h($cat) ?>"><?= h($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          <span class="form-label">Title</span>
          <input class="form-input" type="text" name="title" required placeholder="SOP title" />
        </label>
        <label>
          <span class="form-label">Version</span>
          <input class="form-input" type="text" name="version" value="1.0" required />
        </label>
        <label>
          <span class="form-label">Effective date</span>
          <input class="form-input" type="date" name="effective_date" />
        </label>
        <label>
          <span class="form-label">Review date</span>
          <input class="form-input" type="date" name="review_date" />
        </label>
        <label class="form-grid" style="grid-column:1/-1;">
          <span class="form-label">Summary</span>
          <textarea class="form-input" name="summary" rows="3" placeholder="Brief SOP summary"></textarea>
        </label>
        <label class="form-grid" style="grid-column:1/-1;">
          <span class="form-label">Upload SOP document</span>
          <input class="form-input" type="file" name="sop_file" accept="application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/*,text/plain" required />
        </label>
      </div>
      <button type="submit" class="btn">Create SOP</button>
    </form>
  </div>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">SOP Library</h2>
    <table>
      <thead>
        <tr><th>Title</th><th>Category</th><th>Version</th><th>Status</th><th>Updated</th><th>History</th><th>File</th><th>Approved by</th></tr>
      </thead>
      <tbody>
        <?php if (empty($sops)): ?>
          <tr><td colspan="8" style="color:#5E655C;">No SOPs have been created yet.</td></tr>
        <?php else: foreach ($sops as $sop): ?>
          <?php $historyParams = 'selected_sop=' . h((string)$sop['id']); if ($categoryFilter !== 'all') $historyParams .= '&category=' . urlencode($categoryFilter); if ($searchQuery !== '') $historyParams .= '&q=' . urlencode($searchQuery); ?>
          <tr>
            <td><?= h($sop['title']) ?></td>
            <td><?= h($sop['category']) ?></td>
            <td>
              <?= h($sop['version']) ?>
              <?php if (!empty($versionMap[$sop['id']])): ?>
                <small style="color:#5E655C;display:block;margin-top:4px;"><?= h((string)count($versionMap[$sop['id']])) ?> version<?= count($versionMap[$sop['id']]) === 1 ? '' : 's' ?></small>
              <?php endif; ?>
            </td>
            <td><span class="badge <?= sopStatusClass($sop['status']) ?>"><?= h(ucfirst(str_replace('_', ' ', $sop['status']))) ?></span></td>
            <td><?= h(date('d M Y', strtotime($sop['updated_at'] ?? $sop['created_at']))) ?></td>
            <td><a class="btn btn-secondary" href="sop-library.php?<?= $historyParams ?>">History</a></td>
            <td><a class="btn btn-secondary" href="<?= h($sop['filepath']) ?>" target="_blank">Download</a></td>
            <td><?= h($sop['approver_name'] ?? '-') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <?php if ($selectedSop): ?>
  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Version History for <?= h($selectedSop['title']) ?></h2>
    <?php if (!empty($selectedVersions)): ?>
      <table>
        <thead><tr><th>Version</th><th>Uploaded</th><th>Uploaded by</th><th>Notes</th><th>File</th></tr></thead>
        <tbody>
          <?php foreach ($selectedVersions as $version): ?>
            <tr>
              <td><?= h($version['version']) ?></td>
              <td><?= h(date('d M Y', strtotime($version['uploaded_at']))) ?></td>
              <td><?= h(\DB::fetch('SELECT name FROM users WHERE id = ?', [$version['uploaded_by']])['name'] ?? 'Unknown') ?></td>
              <td><?= h($version['notes'] ?? '-') ?></td>
              <td><a class="btn btn-secondary" href="<?= h($version['filepath']) ?>" target="_blank">Download</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p style="color:#5E655C;">No version history is available for this SOP yet.</p>
    <?php endif; ?>
  </div>

  <?php if (!empty($selectedActivity)): ?>
  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">SOP Activity Log</h2>
    <table>
      <thead><tr><th>Event</th><th>User</th><th>Detail</th><th>Date</th></tr></thead>
      <tbody>
        <?php foreach ($selectedActivity as $activity): ?>
          <tr>
            <td><?= h($activity['action']) ?></td>
            <td><?= h($activity['actor_name'] ?? 'System') ?></td>
            <td><?= h($activity['detail'] ?? '-') ?></td>
            <td><?= h(date('d M Y H:i', strtotime($activity['created_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Upload New SOP Version</h2>
    <form method="POST" action="/actions/process.php" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="upload_sop_version" />
      <input type="hidden" name="sop_id" value="<?= h((string)$selectedSop['id']) ?>" />
      <div class="form-grid">
        <label>
          <span class="form-label">Version label</span>
          <input class="form-input" type="text" name="version" required placeholder="e.g. 1.1, 2.0" />
        </label>
        <label>
          <span class="form-label">Upload SOP file</span>
          <input class="form-input" type="file" name="sop_version_file" accept="application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,image/*,text/plain" required />
        </label>
        <label class="form-grid" style="grid-column:1/-1;">
          <span class="form-label">Notes</span>
          <textarea class="form-input" name="notes" rows="3" placeholder="What changed in this version?"></textarea>
        </label>
      </div>
      <button type="submit" class="btn">Upload version</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if (!empty($pendingApprovals)): ?>
  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Pending Approvals</h2>
    <table>
      <thead><tr><th>Title</th><th>Category</th><th>Version</th><th>Creator</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($pendingApprovals as $sop): ?>
          <tr>
            <td><?= h($sop['title']) ?></td>
            <td><?= h($sop['category']) ?></td>
            <td><?= h($sop['version']) ?></td>
            <td><?= h($sop['creator_name'] ?? 'Unknown') ?></td>
            <td>
              <form method="POST" action="/actions/process.php" style="margin:0;display:inline-block;">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="approve_sop" />
                <input type="hidden" name="sop_id" value="<?= h((string)$sop['id']) ?>" />
                <button type="submit" class="btn">Approve</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if (!empty($sops)): ?>
  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Training & Compliance Actions</h2>
    <div class="form-grid">
      <form method="POST" action="/actions/process.php" style="background:rgba(255,255,255,0.02);padding:18px;border-radius:16px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="record_sop_training" />
        <label class="form-label">Select SOP</label>
        <select aria-label="Select SOP" class="select" name="sop_id" required>
          <?php foreach ($sops as $sop): ?>
            <option value="<?= h((string)$sop['id']) ?>"><?= h($sop['title'] . ' (' . $sop['version'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
        <label class="form-label">Trainee User ID</label>
        <input aria-label="Trainee User ID" class="form-input" type="number" name="trainee_id" placeholder="Leave blank for current user" />
        <label class="form-label">Training status</label>
        <select aria-label="Training status" class="select" name="status">
          <option value="completed">Completed</option>
          <option value="in_progress">In progress</option>
          <option value="scheduled">Scheduled</option>
        </select>
        <label class="form-label">Remarks</label>
        <textarea aria-label="Remarks" class="form-input" name="remarks" rows="3" placeholder="Training notes"></textarea>
        <button type="submit" class="btn">Record Training</button>
      </form>

      <form method="POST" action="/actions/process.php" style="background:rgba(255,255,255,0.02);padding:18px;border-radius:16px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="record_sop_compliance" />
        <label class="form-label">Select SOP</label>
        <select aria-label="Select SOP" class="select" name="sop_id" required>
          <?php foreach ($sops as $sop): ?>
            <option value="<?= h((string)$sop['id']) ?>"><?= h($sop['title'] . ' (' . $sop['version'] . ')') ?></option>
          <?php endforeach; ?>
        </select>
        <label class="form-label">Audit result</label>
        <select aria-label="Audit result" class="select" name="result">
          <option value="pass">Pass</option>
          <option value="fail">Fail</option>
        </select>
        <label class="form-label">Follow-up by (User ID)</label>
        <input aria-label="Follow-up by (User ID)" class="form-input" type="number" name="follow_up_by" placeholder="Optional user ID" />
        <label class="form-label">Audit notes</label>
        <textarea aria-label="Audit notes" class="form-input" name="notes" rows="3" placeholder="Compliance observations"></textarea>
        <button type="submit" class="btn">Record Compliance</button>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!empty($trainingRecords)): ?>
  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Recent Training Records</h2>
    <table>
      <thead><tr><th>SOP</th><th>Trainee</th><th>Status</th><th>Date</th></tr></thead>
      <tbody>
        <?php foreach ($trainingRecords as $training): ?>
          <tr>
            <td><?= h($training['sop_title'] ?? '-') ?></td>
            <td><?= h($training['trainee_name'] ?? 'Unknown') ?></td>
            <td><?= h(ucfirst($training['status'])) ?></td>
            <td><?= h(date('d M Y', strtotime($training['trained_at']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if (!empty($complianceAudits)): ?>
  <div class="card">
    <h2 style="margin-top:0;color:#1B1D1A;">Recent Compliance Audits</h2>
    <table>
      <thead><tr><th>SOP</th><th>Auditor</th><th>Result</th><th>Date</th></tr></thead>
      <tbody>
        <?php foreach ($complianceAudits as $audit): ?>
          <tr>
            <td><?= h($audit['sop_title'] ?? '-') ?></td>
            <td><?= h($audit['auditor_name'] ?? 'Unknown') ?></td>
            <td><?= h(ucfirst($audit['result'])) ?></td>
            <td><?= h(date('d M Y', strtotime($audit['audit_date']))) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
