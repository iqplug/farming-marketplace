<?php
require_once __DIR__ . '/../config/helpers.php';
requireAdmin('/admin/login.php');

$hasOps = dbTableExists('ops_tasks');
$hasShipments = dbTableExists('ops_shipments');
$hasCompliance = dbTableExists('compliance_checks');
$tasks = $hasOps ? \DB::fetchAll('SELECT * FROM ops_tasks ORDER BY FIELD(status, "open", "in_progress", "review", "completed"), due_date ASC LIMIT 12') : [];
$shipments = $hasShipments ? \DB::fetchAll('SELECT s.*, o.order_ref FROM ops_shipments s LEFT JOIN orders o ON o.id=s.order_id ORDER BY s.created_at DESC LIMIT 12') : [];
$checks = $hasCompliance ? \DB::fetchAll('SELECT * FROM compliance_checks ORDER BY due_date ASC LIMIT 12') : [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Operations — IQP Farms</title>
  <meta name="description" content="Operations workspace for tasks, shipments, and compliance monitoring." />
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
    .badge{display:inline-flex;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;}
    .badge-open{background:#134e24;color:#dcfce7;}
    .badge-progress{background:#854d0e;color:#fde68a;}
    .badge-completed{background:#0f766e;color:#d1fae5;}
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
*{box-sizing:border-box}
img{max-width:100%;height:auto}
.page-wrap{overflow-x:clip}
@media(max-width:900px){
  .page-wrap{padding:18px 12px 40px}
  table{display:block;width:100%;overflow-x:auto;white-space:nowrap;-webkit-overflow-scrolling:touch}
  h1{font-size:20px!important}h2{font-size:17px!important}
}
@media(max-width:560px){
  .page-wrap{padding:14px 8px 32px}
  input,select,textarea,button{max-width:100%}
}
</style>
</head>
<body>
<?php include __DIR__ . '/../partials/header.php'; ?>
<main class="page-wrap">
  <div class="section-header">
    <div>
      <h1>Operations Board</h1>
      <p>Coordinate tasks, shipments, and compliance across your orders and farm operations.</p>
    </div>
    <a href="business.php" class="btn">Back to Business OS</a>
  </div>

  <?php if ($hasOps): ?>
  <div class="card form-card">
    <h2>New Operational Action</h2>
    <form method="POST" action="/actions/process.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_ops_task" />
      <div class="form-grid">
        <div>
          <label class="form-label" for="task_title">Task</label>
          <input class="form-input" id="task_title" name="title" type="text" placeholder="Task title" />
        </div>
        <div>
          <label class="form-label" for="assignee_id">Assignee ID</label>
          <input class="form-input" id="assignee_id" name="assignee_id" type="number" placeholder="User ID" />
        </div>
        <div>
          <label class="form-label" for="priority">Priority</label>
          <select class="form-input" id="priority" name="priority">
            <option value="medium">Medium</option>
            <option value="high">High</option>
            <option value="low">Low</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="due_date">Due Date</label>
          <input class="form-input" id="due_date" name="due_date" type="date" />
        </div>
        <div class="form-large">
          <label class="form-label" for="description">Description</label>
          <textarea class="form-input" id="description" name="description" rows="3" placeholder="Optional task details"></textarea>
        </div>
      </div>
      <button type="submit" class="btn">Create Task</button>
    </form>
  </div>
  <div class="card form-card">
    <h2>New Shipment</h2>
    <form method="POST" action="/actions/process.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_ops_shipment" />
      <div class="form-grid">
        <div>
          <label class="form-label" for="order_id">Order ID</label>
          <input class="form-input" id="order_id" name="order_id" type="number" placeholder="123" />
        </div>
        <div>
          <label class="form-label" for="carrier">Carrier</label>
          <input class="form-input" id="carrier" name="carrier" type="text" placeholder="Carrier name" />
        </div>
        <div>
          <label class="form-label" for="tracking_number">Tracking Number</label>
          <input class="form-input" id="tracking_number" name="tracking_number" type="text" placeholder="Tracking ID" />
        </div>
        <div>
          <label class="form-label" for="shipment_status">Shipment Status</label>
          <select class="form-input" id="shipment_status" name="status">
            <option value="pending">Pending</option>
            <option value="shipped">Shipped</option>
            <option value="delivered">Delivered</option>
          </select>
        </div>
      </div>
      <button type="submit" class="btn">Add Shipment</button>
    </form>
  </div>
  <div class="card form-card">
    <h2>New Compliance Check</h2>
    <form method="POST" action="/actions/process.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_compliance_check" />
      <div class="form-grid">
        <div class="form-large">
          <label class="form-label" for="compliance_title">Compliance Title</label>
          <input class="form-input" id="compliance_title" name="title" type="text" placeholder="Compliance check title" />
        </div>
        <div>
          <label class="form-label" for="compliance_status">Status</label>
          <select class="form-input" id="compliance_status" name="status">
            <option value="pending">Pending</option>
            <option value="in_progress">In Progress</option>
            <option value="review">Review</option>
            <option value="completed">Completed</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="owner_id">Owner ID</label>
          <input class="form-input" id="owner_id" name="owner_id" type="number" placeholder="User ID" />
        </div>
        <div class="form-large">
          <label class="form-label" for="compliance_due_date">Due Date</label>
          <input class="form-input" id="compliance_due_date" name="due_date" type="date" />
        </div>
        <div class="form-large">
          <label class="form-label" for="compliance_description">Compliance Description</label>
          <textarea class="form-input" id="compliance_description" name="description" rows="3" placeholder="Describe the compliance check"></textarea>
        </div>
      </div>
      <button type="submit" class="btn">Log Compliance</button>
    </form>
  </div>
  <div class="card">
    <h2>Task Queue</h2>
    <table>
      <thead><tr><th>Task</th><th>Priority</th><th>Status</th><th>Due Date</th></tr></thead>
      <tbody>
        <?php if (empty($tasks)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No operational tasks have been added yet.</td></tr>
        <?php else: foreach ($tasks as $task): ?>
          <tr>
            <td><?= h($task['title']) ?></td>
            <td><?= h(ucfirst($task['priority'] ?? 'medium')) ?></td>
            <td><span class="badge badge-<?= $task['status'] === 'completed' ? 'completed' : ($task['status'] === 'in_progress' ? 'progress' : 'open') ?>"><?= h(ucfirst($task['status'])) ?></span></td>
            <td><?= h($task['due_date'] ?? '-') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="alert">Operations modules are not yet available. Import the latest <code>database/schema.sql</code> to enable operational task tracking.</div>
  <?php endif; ?>
  <?php if ($hasShipments): ?>
    <h2>Task Queue</h2>
    <table>
      <thead><tr><th>Task</th><th>Priority</th><th>Status</th><th>Due Date</th></tr></thead>
      <tbody>
        <?php if (empty($tasks)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No operational tasks have been added yet.</td></tr>
        <?php else: foreach ($tasks as $task): ?>
          <tr>
            <td><?= h($task['title']) ?></td>
            <td><?= h(ucfirst($task['priority'] ?? 'medium')) ?></td>
            <td><span class="badge badge-<?= $task['status'] === 'completed' ? 'completed' : ($task['status'] === 'in_progress' ? 'progress' : 'open') ?>"><?= h(ucfirst($task['status'])) ?></span></td>
            <td><?= h($task['due_date'] ?? '-') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="alert">Operations tasks are not enabled. Import the latest <code>database/schema.sql</code> to enable operational task tracking.</div>
  <?php endif; ?>

  <?php if ($hasShipments): ?>
  <div class="card">
    <h2>Shipment Tracker</h2>
    <table>
      <thead><tr><th>Order</th><th>Carrier</th><th>Tracking</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (empty($shipments)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No shipments have been recorded yet.</td></tr>
        <?php else: foreach ($shipments as $shipment): ?>
          <tr>
            <td><?= h($shipment['order_ref'] ?? 'Unknown') ?></td>
            <td><?= h($shipment['carrier'] ?? '-') ?></td>
            <td><?= h($shipment['tracking_number'] ?? '-') ?></td>
            <td><?= h(ucfirst($shipment['status'] ?? 'pending')) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($hasCompliance): ?>
  <div class="card">
    <h2>Compliance Checks</h2>
    <table>
      <thead><tr><th>Check</th><th>Status</th><th>Due Date</th><th>Owner</th></tr></thead>
      <tbody>
        <?php if (empty($checks)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No compliance checks have been recorded yet.</td></tr>
        <?php else: foreach ($checks as $check): ?>
          <?php
            $owner = 'Unassigned';
            if (!empty($check['owner_id'])) {
              $ownerRow = \DB::fetch('SELECT name FROM users WHERE id=?', [$check['owner_id']]);
              $owner = $ownerRow['name'] ?? 'Unassigned';
            }
          ?>
          <tr>
            <td><?= h($check['title']) ?></td>
            <td><?= h(ucfirst($check['status'] ?? 'pending')) ?></td>
            <td><?= h($check['due_date'] ?? '-') ?></td>
            <td><?= h($owner) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
