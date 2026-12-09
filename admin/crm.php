<?php
require_once __DIR__ . '/../config/helpers.php';

requireAdmin('/admin/login.php');
$crmAllowed = \IqpBox\Security\Permission::can('crm.access');

$typeLabels = [
    'lead' => 'Lead',
    'buyer' => 'Buyer',
    'client' => 'Client',
    'supplier' => 'Supplier',
];
$stageLabels = [
    'lead' => 'Lead',
    'qualified' => 'Qualified',
    'proposal' => 'Proposal',
    'negotiation' => 'Negotiation',
    'won' => 'Won',
    'lost' => 'Lost',
];

$type = preg_replace('/[^a-z]/', '', $_GET['type'] ?? 'all');
$stage = preg_replace('/[^a-z]/', '', $_GET['stage'] ?? 'all');
$search = sanitize($_GET['q'] ?? '');
$contactId = (int)($_GET['id'] ?? 0);

if (!isset($typeLabels[$type]) && $type !== 'all') {
    $type = 'all';
}
if (!isset($stageLabels[$stage]) && $stage !== 'all') {
    $stage = 'all';
}

$summary = \DB::fetch(
    'SELECT
       COUNT(*) AS total,
       SUM(type = "lead") AS leads,
       SUM(type = "buyer") AS buyers,
       SUM(type = "client") AS clients,
       SUM(type = "supplier") AS suppliers
     FROM crm_contacts'
);
$dueFollowups = \DB::fetch('SELECT COUNT(*) AS n FROM crm_followups WHERE completed=0 AND due_at <= NOW()')['n'] ?? 0;
$recentLogs = \DB::fetchAll(
    'SELECT l.*, c.name AS contact_name, u.name AS user_name
     FROM crm_logs l
     JOIN crm_contacts c ON c.id=l.contact_id
     JOIN users u ON u.id=l.user_id
     ORDER BY l.logged_at DESC
     LIMIT 10'
);
$recentContacts = \DB::fetchAll(
    'SELECT id,name,type,pipeline_stage FROM crm_contacts ORDER BY created_at DESC LIMIT 8'
);

$where = ['1=1'];
$params = [];
if ($type !== 'all') {
    $where[] = 'c.type = ?';
    $params[] = $type;
}
if ($stage !== 'all') {
    $where[] = 'c.pipeline_stage = ?';
    $params[] = $stage;
}
if ($search !== '') {
    $where[] = '(c.name LIKE ? OR c.email LIKE ? OR c.company LIKE ? OR c.phone LIKE ?)';
    $params = array_merge($params, ["%$search%","%$search%","%$search%","%$search%"]);
}

$crmRepo = new \IqpBox\Repositories\CrmReadRepository();
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 120;
$offset = ($page - 1) * $perPage;

$contacts = $crmRepo->listContacts($where, $params, $perPage, $offset);
$pipelineCounts = $crmRepo->pipelineCounts();

$contactDetail = null;
$contactNotes = [];
$contactFollowups = [];
$contactLogs = [];
if ($contactId > 0) {
    $contactDetail = \DB::fetch('SELECT * FROM crm_contacts WHERE id=?', [$contactId]);
    if ($contactDetail) {
        $contactNotes = \DB::fetchAll(
            'SELECT n.*, u.name AS user_name FROM crm_notes n JOIN users u ON u.id=n.user_id WHERE n.contact_id=? ORDER BY n.created_at DESC',
            [$contactId]
        );
        $contactFollowups = \DB::fetchAll(
            'SELECT f.*, u.name AS user_name FROM crm_followups f JOIN users u ON u.id=f.user_id WHERE f.contact_id=? ORDER BY f.completed, f.due_at ASC',
            [$contactId]
        );
        $contactLogs = \DB::fetchAll(
            'SELECT l.*, u.name AS user_name FROM crm_logs l JOIN users u ON u.id=l.user_id WHERE l.contact_id=? ORDER BY l.logged_at DESC LIMIT 20',
            [$contactId]
        );
    }
}
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>CRM — IQP Farms</title>
  <meta name="description" content="CRM dashboard for leads, buyers, clients, suppliers and communication tracking." />
  <link rel="stylesheet" href="<?= asset_url('../assets/css/main.min.css') ?>" />
  <link rel="stylesheet" href="<?= asset_url('../assets/css/admin-ui.css') ?>" />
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
  <?php if (!$crmAllowed): ?>
    <div class="card" style="border-color:#FBEAE6;">
      <h2>CRM Access Restricted</h2>
      <p>Only platform staff and verified sellers can manage leads and client communications.</p>
      <p><a href="/index.html" class="btn btn-outline">Return to Marketplace</a></p>
    </div>
  <?php else: ?>
  <div class="section-header">
    <div>
      <h1>CRM Workspace</h1>
      <p style="color:#0D4D2C;max-width:720px;">Manage your lead pipeline, buyer and supplier relationships, follow-ups, notes, email tracking and WhatsApp communication in one place.</p>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;align-items:center;">
      <a href="#new-contact" class="btn btn-green">New Contact</a>
      <a href="#contacts" class="btn btn-outline">View Contacts</a>
    </div>
  </div>
  <div class="grid-4">
    <div class="card">
      <h2>Total CRM Contacts</h2>
      <p style="font-size:36px;font-weight:800;color:#12633A;"><?= h($summary['total'] ?? 0) ?></p>
      <p>Leads, buyers, clients and suppliers in your pipeline.</p>
    </div>
    <div class="card">
      <h2>Active Leads</h2>
      <p style="font-size:36px;font-weight:800;color:#12633A;"><?= h($summary['leads'] ?? 0) ?></p>
      <p>Fresh opportunities to qualify and convert.</p>
    </div>
    <div class="card">
      <h2>Due Follow-ups</h2>
      <p style="font-size:36px;font-weight:800;color:#12633A;"><?= h($dueFollowups) ?></p>
      <p>Actions you need to complete today.</p>
    </div>
    <div class="card">
      <h2>Recent Activity</h2>
      <p style="font-size:36px;font-weight:800;color:#12633A;"><?= h(count($recentLogs)) ?></p>
      <p>Comm logged in the last sessions.</p>
    </div>
  </div>

  <div class="crm-grid">
    <section class="crm-panel">
      <div class="card" id="new-contact">
        <h2>Create CRM Contact</h2>
        <form method="POST" action="/actions/process.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="create_crm_contact"/>
          <div class="form-grid">
            <label><input class="form-input" type="text" name="name" placeholder="Name" required></label>
            <label><input class="form-input" type="text" name="company" placeholder="Company"></label>
            <label><input class="form-input" type="email" name="email" placeholder="Email"></label>
            <label><input class="form-input" type="text" name="phone" placeholder="Phone"></label>
          </div>
          <div class="form-grid" style="margin-top:14px;">
            <label>
              <select class="form-select" name="type" aria-label="Contact type">
                <?php foreach ($typeLabels as $key => $label): ?>
                <option value="<?= h($key) ?>"><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>
              <select class="form-select" name="pipeline_stage" aria-label="Pipeline stage">
                <?php foreach ($stageLabels as $key => $label): ?>
                <option value="<?= h($key) ?>"><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>
          <label style="margin-top:14px;"><input class="form-input" type="text" name="source" placeholder="Source (WhatsApp, Referral, Market, Email)"></label>
          <button class="btn btn-green" style="margin-top:16px;">Save Contact</button>
        </form>
      </div>

      <div class="card">
        <h2>Filter Contacts</h2>
        <form method="GET" action="crm.php">
          <div class="form-grid">
            <label>
              <select class="form-select" name="type" aria-label="Contact type">
                <option value="all">All Types</option>
                <?php foreach ($typeLabels as $key => $label): ?>
                <option value="<?= h($key) ?>" <?= $type === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label>
              <select class="form-select" name="stage" aria-label="Pipeline stage">
                <option value="all">All Stages</option>
                <?php foreach ($stageLabels as $key => $label): ?>
                <option value="<?= h($key) ?>" <?= $stage === $key ? 'selected' : '' ?>><?= h($label) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>
          <label style="margin-top:14px;">
            <input class="form-input" type="text" name="q" value="<?= h($search) ?>" placeholder="Search contacts, email, company or phone" />
          </label>
          <button class="btn btn-outline" style="margin-top:14px;">Apply Filters</button>
        </form>
      </div>

      <div class="card">
        <h2>Quick Pipeline</h2>
        <div class="mini-list">
          <?php foreach ($stageLabels as $key => $label):
              $count = $pipelineCounts[$key] ?? 0;
          ?>
          <div class="mini-item">
            <strong><?= h($label) ?></strong>
            <span><?= h($count) ?> contacts</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <section class="crm-panel">
      <div class="card">
        <h2>Recent Activity</h2>
        <div class="note-box">
          <?php if (empty($recentLogs)): ?>
            <p style="color:#5E655C;">No communication logged yet.</p>
          <?php else: ?>
            <?php foreach ($recentLogs as $log): ?>
              <div class="note-row">
                <strong><?= h($log['contact_name']) ?> · <?= strtoupper(h($log['channel'])) ?></strong>
                <div style="font-size:13px;color:#0D4D2C;"><?= h($log['subject'] ?: ucfirst($log['channel'])) ?> • <?= h($log['direction']) ?> • <?= h($log['status'] ?? 'logged') ?></div>
                <span class="note-time">By <?= h($log['user_name']) ?> · <?= h(date('d M Y H:i', strtotime($log['logged_at']))) ?></span>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <div class="card">
        <h2>Recent Contacts</h2>
        <div class="mini-list">
          <?php foreach ($recentContacts as $recent): ?>
          <div class="mini-item">
            <strong><?= h($recent['name']) ?></strong>
            <span><?= h($typeLabels[$recent['type']] ?? $recent['type']) ?> • <?= h($stageLabels[$recent['pipeline_stage']] ?? $recent['pipeline_stage']) ?></span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  </div>

  <section class="card list-card" id="contacts">
    <h2>Contact Pipeline</h2>
    <table>
      <thead>
        <tr>
          <th>Name</th>
          <th>Type</th>
          <th>Stage</th>
          <th>Due</th>
          <th>Notes</th>
          <th>Logs</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($contacts as $contact): ?>
        <tr onclick="window.location='crm.php?id=<?= $contact['id'] ?>'" style="cursor:pointer;">
          <td><?= h($contact['name']) ?><?php if ($contact['company']): ?> <span style="color:#5E655C;font-size:12px;display:block;"><?= h($contact['company']) ?></span><?php endif; ?></td>
          <td><?= h($typeLabels[$contact['type']] ?? ucfirst($contact['type'])) ?></td>
          <td><?= h($stageLabels[$contact['pipeline_stage']] ?? ucfirst($contact['pipeline_stage'])) ?></td>
          <td><?= h($contact['due_followups'] ? $contact['due_followups'] . ' due' : 'None') ?></td>
          <td><?= h($contact['note_count']) ?></td>
          <td><?= h($contact['log_count']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <?php if ($contactDetail): ?>
  <section class="crm-grid" style="margin-top:24px;">
    <div class="crm-panel">
      <div class="card">
        <div class="media-row">
          <div>
            <h2><?= h($contactDetail['name']) ?></h2>
            <p style="color:#0D4D2C;margin:8px 0;"><?= h($contactDetail['company'] ?: 'No company specified') ?></p>
            <div class="status-pill <?= $contactDetail['pipeline_stage'] === 'lost' ? 'status-lost' : ($contactDetail['pipeline_stage'] === 'won' ? 'status-won' : '') ?>">
              <?= h($stageLabels[$contactDetail['pipeline_stage']] ?? ucfirst($contactDetail['pipeline_stage'])) ?>
            </div>
          </div>
          <div style="text-align:right;">
            <p style="font-size:14px;color:#5E655C;">Type</p>
            <strong><?= h($typeLabels[$contactDetail['type']] ?? ucfirst($contactDetail['type'])) ?></strong>
          </div>
        </div>
        <div style="margin-top:18px;display:grid;gap:12px;">
          <div class="mini-item"><strong>Email</strong><span><?= h($contactDetail['email'] ?: 'Not set') ?></span></div>
          <div class="mini-item"><strong>Phone</strong><span><?= h($contactDetail['phone'] ?: 'Not set') ?></span></div>
          <div class="mini-item"><strong>Source</strong><span><?= h($contactDetail['source'] ?: 'Unknown') ?></span></div>
          <div class="mini-item"><strong>Follow-ups</strong><span><?= h($contactDetail['followups_count']) ?> scheduled</span></div>
        </div>
      </div>

      <div class="card">
        <h2>Schedule Follow-up</h2>
        <form method="POST" action="/actions/process.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_crm_followup" />
          <input type="hidden" name="contact_id" value="<?= $contactDetail['id'] ?>" />
          <label class="form-label"><input class="form-input" type="datetime-local" name="due_at" required></label>
          <label style="margin-top:12px;"><textarea class="form-textarea" name="note" placeholder="Follow-up note or task"></textarea></label>
          <button class="btn btn-green" style="margin-top:14px;">Schedule Follow-up</button>
        </form>
      </div>

      <div class="card">
        <h2>WhatsApp Quick Action</h2>
        <form method="POST" action="/actions/process.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="send_crm_whatsapp" />
          <input type="hidden" name="contact_id" value="<?= $contactDetail['id'] ?>" />
          <label><textarea class="form-textarea" name="message" rows="4">Hello <?= h($contactDetail['name']) ?>, I am following up on our conversation.</textarea></label>
          <button class="btn btn-green" style="margin-top:14px;">Open WhatsApp &amp; Log</button>
        </form>
      </div>
    </div>

    <div class="crm-panel">
      <div class="card note-box">
        <h2>Contact Notes</h2>
        <form method="POST" action="/actions/process.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="add_crm_note" />
          <input type="hidden" name="contact_id" value="<?= $contactDetail['id'] ?>" />
          <label><textarea class="form-textarea" name="note" placeholder="Write a note for this contact" required></textarea></label>
          <button class="btn btn-outline" style="margin-top:14px;">Save Note</button>
        </form>
        <?php if (empty($contactNotes)): ?>
          <p style="color:#5E655C;margin-top:16px;">No notes yet.</p>
        <?php else: ?>
          <?php foreach ($contactNotes as $note): ?>
            <div class="note-row">
              <strong><?= h($note['user_name']) ?></strong>
              <p style="margin:8px 0;color:#1B1D1A;"><?= h($note['note']) ?></p>
              <span class="note-time"><?= h(date('d M Y H:i', strtotime($note['created_at']))) ?></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="card followup-box">
        <h2>Follow-up Timeline</h2>
        <?php if (empty($contactFollowups)): ?>
          <p style="color:#5E655C;">No follow-ups scheduled.</p>
        <?php else: ?>
          <?php foreach ($contactFollowups as $followup): ?>
            <div class="followup-row">
              <strong><?= h($followup['note'] ?: 'Follow-up') ?></strong>
              <span class="note-time">Due <?= h(date('d M Y H:i', strtotime($followup['due_at']))) ?> • Assigned by <?= h($followup['user_name']) ?></span>
              <?php if ($followup['completed']): ?>
                <span class="status-pill status-won" style="margin-top:8px;">Completed</span>
              <?php else: ?>
                <form method="POST" action="/actions/process.php" style="margin-top:10px;display:inline-block;">
                  <?= csrfField() ?>
                  <input type="hidden" name="action" value="complete_crm_followup" />
                  <input type="hidden" name="followup_id" value="<?= $followup['id'] ?>" />
                  <button class="btn btn-sm btn-outline">Mark completed</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <div class="card log-box">
        <h2>Communication Logs</h2>
        <form method="POST" action="/actions/process.php">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="log_crm_communication" />
          <input type="hidden" name="contact_id" value="<?= $contactDetail['id'] ?>" />
          <div class="form-grid">
            <label>
              <select class="form-select" name="channel" aria-label="Channel">
                <option value="email">Email</option>
                <option value="whatsapp">WhatsApp</option>
                <option value="call">Call</option>
                <option value="meeting">Meeting</option>
                <option value="chat">Chat</option>
              </select>
            </label>
            <label>
              <select class="form-select" name="direction" aria-label="Direction">
                <option value="outgoing">Outgoing</option>
                <option value="incoming">Incoming</option>
              </select>
            </label>
          </div>
          <label style="margin-top:12px;"><input class="form-input" type="text" name="subject" placeholder="Subject or summary" aria-label="Subject or summary"></label>
          <label style="margin-top:12px;"><textarea class="form-textarea" name="message" placeholder="Message or log details" aria-label="Message or log details"></textarea></label>
          <label style="margin-top:12px;">
            <select class="form-select" name="status" aria-label="Follow-up status">
              <option value="">Status</option>
              <option value="sent">Sent</option>
              <option value="opened">Opened</option>
              <option value="clicked">Clicked</option>
              <option value="delivered">Delivered</option>
            </select>
          </label>
          <button class="btn btn-outline" style="margin-top:14px;">Add Log</button>
        </form>
        <?php if (empty($contactLogs)): ?>
          <p style="color:#5E655C;margin-top:16px;">No communication logs yet.</p>
        <?php else: ?>
          <?php foreach ($contactLogs as $log): ?>
            <div class="log-row">
              <strong><?= h(strtoupper($log['channel'])) ?> - <?= h(ucfirst($log['direction'])) ?></strong>
              <div style="font-size:13px;color:#0D4D2C;"><?= h($log['subject'] ?: 'No subject') ?> • <?= h($log['status'] ?? 'logged') ?></div>
              <p style="margin:8px 0;color:#1B1D1A;"><?= h($log['message'] ?: '(no details)') ?></p>
              <span class="log-time">By <?= h($log['user_name']) ?> · <?= h(date('d M Y H:i', strtotime($log['logged_at']))) ?></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </section>
  <?php endif; ?>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
