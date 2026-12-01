<?php
require_once __DIR__ . '/../config/helpers.php';
requireAdmin('/admin/login.php');

// == CEO-ONLY GATE: superadmin required ==
if ((auth()['role'] ?? '') !== 'superadmin') {
    flash('error', 'This section is restricted to the CEO account.');
    redirect('/admin/');
}

$hasHR = dbTableExists('employees');
$hasPayroll = dbTableExists('payroll_runs');
$hasTimesheets = dbTableExists('timesheets');

$employees = $hasHR ? \DB::fetchAll('SELECT e.*, u.name AS user_name FROM employees e LEFT JOIN users u ON u.id=e.user_id ORDER BY e.hire_date DESC LIMIT 12') : [];
$payrollRuns = $hasPayroll ? \DB::fetchAll('SELECT * FROM payroll_runs ORDER BY created_at DESC LIMIT 8') : [];
$timesheets = $hasTimesheets ? \DB::fetchAll('SELECT t.*, u.name AS employee_name FROM timesheets t LEFT JOIN users u ON u.id=t.employee_id ORDER BY t.work_date DESC LIMIT 8') : [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>HR — IQP Farms</title>
  <meta name="description" content="Human resources workspace for employee records, payroll, and timesheets." />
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
    .badge-active{background:#133e2a;color:#d1fae5;}
    .badge-paused{background:#422a0f;color:#fef3c7;}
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
      <h1>HR Workspace</h1>
      <p>Track employee headcount, payroll runs, and timesheet activity for your farm business.</p>
    </div>
    <a href="business.php" class="btn">Back to Business OS</a>
  </div>

  <?php if ($hasHR): ?>
    <div class="card form-card">
      <h2>Quick HR Actions</h2>
      <form method="POST" action="/actions/process.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_employee" />
        <div class="form-grid">
          <div>
            <label class="form-label" for="position">Position</label>
            <input class="form-input" id="position" name="position" type="text" placeholder="Farm Manager" />
          </div>
          <div>
            <label class="form-label" for="department">Department</label>
            <input class="form-input" id="department" name="department" type="text" placeholder="Operations" />
          </div>
          <div>
            <label class="form-label" for="hire_date">Hire Date</label>
            <input class="form-input" id="hire_date" name="hire_date" type="date" />
          </div>
          <div>
            <label class="form-label" for="status">Status</label>
            <select class="form-input" id="status" name="status">
              <option value="active">Active</option>
              <option value="paused">Paused</option>
              <option value="terminated">Terminated</option>
            </select>
          </div>
          <div class="form-large">
            <label class="form-label" for="location">Location</label>
            <input class="form-input" id="location" name="location" type="text" placeholder="Farm, Warehouse, HQ" />
          </div>
          <div class="form-large">
            <label class="form-label" for="notes">Notes</label>
            <textarea class="form-input" id="notes" name="notes" rows="2" placeholder="Optional notes"></textarea>
          </div>
        </div>
        <button type="submit" class="btn">Add Employee</button>
      </form>
    </div>
    <div class="card form-card">
      <h2>Record Timesheet</h2>
      <form method="POST" action="/actions/process.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_timesheet" />
        <div class="form-grid">
          <div>
            <label class="form-label" for="employee_id">Employee ID</label>
            <input class="form-input" id="employee_id" name="employee_id" type="number" placeholder="Employee ID" />
          </div>
          <div>
            <label class="form-label" for="work_date">Work Date</label>
            <input class="form-input" id="work_date" name="work_date" type="date" />
          </div>
          <div>
            <label class="form-label" for="hours">Hours</label>
            <input class="form-input" id="hours" name="hours" type="number" step="0.25" placeholder="8" />
          </div>
          <div class="form-large">
            <label class="form-label" for="notes">Notes</label>
            <textarea class="form-input" id="notes" name="notes" rows="2" placeholder="Work summary"></textarea>
          </div>
        </div>
        <button type="submit" class="btn">Save Timesheet</button>
      </form>
    </div>
    <div class="card form-card">
      <h2>Payroll Run</h2>
      <form method="POST" action="/actions/process.php">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="create_payroll_run" />
        <div class="form-grid">
          <div>
            <label class="form-label" for="employee_id_payroll">Employee ID</label>
            <input class="form-input" id="employee_id_payroll" name="employee_id" type="number" placeholder="Employee ID" />
          </div>
          <div>
            <label class="form-label" for="pay_period_start">Period Start</label>
            <input class="form-input" id="pay_period_start" name="pay_period_start" type="date" />
          </div>
          <div>
            <label class="form-label" for="pay_period_end">Period End</label>
            <input class="form-input" id="pay_period_end" name="pay_period_end" type="date" />
          </div>
          <div>
            <label class="form-label" for="gross_pay">Gross Pay</label>
            <input class="form-input" id="gross_pay" name="gross_pay" type="number" step="0.01" placeholder="0.00" />
          </div>
          <div>
            <label class="form-label" for="net_pay">Net Pay</label>
            <input class="form-input" id="net_pay" name="net_pay" type="number" step="0.01" placeholder="0.00" />
          </div>
          <div>
            <label class="form-label" for="status_payroll">Status</label>
            <select class="form-input" id="status_payroll" name="status">
              <option value="pending">Pending</option>
              <option value="processed">Processed</option>
              <option value="completed">Completed</option>
            </select>
          </div>
        </div>
        <button type="submit" class="btn">Create Payroll</button>
      </form>
    </div>
    <div class="card">
      <h2>Employees</h2>
      <table>
        <thead><tr><th>Employee</th><th>Position</th><th>Department</th><th>Hire Date</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (empty($employees)): ?>
            <tr><td colspan="5" style="color:#6b7280;">No employee records yet.</td></tr>
          <?php else: foreach ($employees as $employee): ?>
            <tr>
              <td><?= h($employee['user_name'] ?? 'Unknown') ?></td>
              <td><?= h($employee['position'] ?? '—') ?></td>
              <td><?= h($employee['department'] ?? '—') ?></td>
              <td><?= h($employee['hire_date'] ?? '-') ?></td>
              <td><span class="badge <?= $employee['status'] === 'active' ? 'badge-active' : 'badge-paused' ?>"><?= h(ucfirst($employee['status'])) ?></span></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="alert">HR modules are not yet available. Import the latest <code>database/schema.sql</code> to enable employees, payroll, and timesheet tracking.</div>
  <?php endif; ?>

  <?php if ($hasPayroll): ?>
  <div class="card">
    <h2>Payroll Runs</h2>
    <table>
      <thead><tr><th>Period</th><th>Gross</th><th>Net</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (empty($payrollRuns)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No payroll runs recorded.</td></tr>
        <?php else: foreach ($payrollRuns as $run): ?>
          <tr>
            <td><?= h($run['pay_period_start'] . ' → ' . $run['pay_period_end']) ?></td>
            <td><?= fmt((float)$run['gross_pay']) ?></td>
            <td><?= fmt((float)$run['net_pay']) ?></td>
            <td><?= h(ucfirst($run['status'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($hasTimesheets): ?>
  <div class="card">
    <h2>Recent Timesheets</h2>
    <table>
      <thead><tr><th>Employee</th><th>Date</th><th>Hours</th><th>Notes</th></tr></thead>
      <tbody>
        <?php if (empty($timesheets)): ?>
          <tr><td colspan="4" style="color:#6b7280;">No timesheet entries yet.</td></tr>
        <?php else: foreach ($timesheets as $entry): ?>
          <tr>
            <td><?= h($entry['employee_name'] ?? 'Unknown') ?></td>
            <td><?= h($entry['work_date']) ?></td>
            <td><?= h((string)$entry['hours']) ?></td>
            <td><?= h($entry['notes'] ?? '-') ?></td>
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
