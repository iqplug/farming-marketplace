<?php
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin('/admin/login.php');

// == CEO-ONLY GATE: superadmin required ==
if ((auth()['role'] ?? '') !== 'superadmin') {
    flash('error', 'This section is restricted to the CEO account.');
    redirect('/admin/');
}

// Safe defaults for module status flags
$opsEnabled = $opsEnabled ?? (function_exists('dbTableExists') && dbTableExists('ops_tasks'));
// Counts for the Operations card (were never set, so this page failed whenever the operations tables existed)
$opsCount = function (string $sql): int { try { return (int)(\DB::fetch($sql)['n'] ?? 0); } catch (\Throwable $e) { return 0; } };
$pendingTasks = $opsEnabled ? $opsCount("SELECT COUNT(*) n FROM ops_tasks WHERE status NOT IN ('done','completed','cancelled')") : 0;
$pendingShipments = $opsEnabled ? $opsCount("SELECT COUNT(*) n FROM ops_shipments WHERE status NOT IN ('delivered','cancelled')") : 0;
$pendingCompliance = $opsEnabled ? $opsCount("SELECT COUNT(*) n FROM compliance_checks WHERE status NOT IN ('done','passed','closed')") : 0;

$ordersCount = \DB::fetch('SELECT COUNT(*) AS n FROM orders')['n'] ?? 0;
$productsCount = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status = "active"')['n'] ?? 0;
$buyersCount = \DB::fetch('SELECT COUNT(*) AS n FROM users WHERE role = "buyer" AND status = "active"')['n'] ?? 0;
$suppliersCount = \DB::fetch('SELECT COUNT(*) AS n FROM users WHERE role IN ("farmer","wholesaler") AND status = "active"')['n'] ?? 0;
$crmEnabled = dbTableExists('crm_contacts');
$crmCount = $crmEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM crm_contacts')['n'] ?? 0 : 0;
$activeLeads = $crmEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM crm_contacts WHERE type = "lead"')['n'] ?? 0 : 0;
$dueFollowups = dbTableExists('crm_followups') ? \DB::fetch('SELECT COUNT(*) AS n FROM crm_followups WHERE completed = 0 AND due_at <= NOW()')['n'] ?? 0 : 0;

$ordersToday = \DB::fetch('SELECT COUNT(*) AS n FROM orders WHERE DATE(created_at) = CURDATE()')['n'] ?? 0;
$ordersPending = \DB::fetch('SELECT COUNT(*) AS n FROM orders WHERE status IN ("pending","processing","shipped")')['n'] ?? 0;
$ordersDelivered = \DB::fetch('SELECT COUNT(*) AS n FROM orders WHERE status IN ("delivered","completed")')['n'] ?? 0;
$revenuePaid = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status = "paid"')['n'] ?? 0;
$revenueAll = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders')['n'] ?? 0;

$expensesEnabled = dbTableExists('finance_expenses');
$expenseTotal = $expensesEnabled ? \DB::fetch('SELECT COALESCE(SUM(amount),0) AS n FROM finance_expenses')['n'] ?? 0 : 0;
$financeEnabled = dbTableExists('finance_transactions') || dbTableExists('finance_invoices') || $expensesEnabled;
$financeTxCount = dbTableExists('finance_transactions') ? \DB::fetch('SELECT COUNT(*) AS n FROM finance_transactions')['n'] ?? 0 : 0;
$invoiceCount = dbTableExists('finance_invoices') ? \DB::fetch('SELECT COUNT(*) AS n FROM finance_invoices')['n'] ?? 0 : 0;
$expenseCount = $expensesEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM finance_expenses')['n'] ?? 0 : 0;
$cashflow = dbTableExists('finance_transactions')
    ? \DB::fetch('SELECT COALESCE(SUM(CASE WHEN type = "income" THEN amount WHEN type = "expense" THEN -amount ELSE 0 END),0) AS n FROM finance_transactions')['n'] ?? 0
    : ($revenuePaid - $expenseTotal);
$sellerPayouts = dbTableExists('seller_payouts') ? \DB::fetch('SELECT COALESCE(SUM(amount),0) AS n FROM seller_payouts WHERE status IN ("requested","processing")')['n'] ?? 0 : 0;

$inventoryEnabled = dbTableExists('inventory_adjustments') || dbTableExists('inventory_locations');
$inventoryLocations = dbTableExists('inventory_locations') ? \DB::fetch('SELECT COUNT(*) AS n FROM inventory_locations')['n'] ?? 0 : 0;
$lowStockCount = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status = "active" AND stock <= GREATEST(moq, 10)')['n'] ?? 0;
$totalActiveProducts = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status = "active"')['n'] ?? 0;
$lowStockPct = $totalActiveProducts > 0 ? round(($lowStockCount / $totalActiveProducts) * 100, 1) : 0;

$hrEnabled = dbTableExists('employees') || dbTableExists('payroll_runs') || dbTableExists('timesheets');
$employeeCount = dbTableExists('employees') ? \DB::fetch('SELECT COUNT(*) AS n FROM employees')['n'] ?? 0 : 0;
$payrollCount = dbTableExists('payroll_runs') ? \DB::fetch('SELECT COUNT(*) AS n FROM payroll_runs')['n'] ?? 0 : 0;
$timesheetCount = dbTableExists('timesheets') ? \DB::fetch('SELECT COUNT(*) AS n FROM timesheets')['n'] ?? 0 : 0;
$totalHours = dbTableExists('timesheets') ? \DB::fetch('SELECT COALESCE(SUM(hours),0) AS n FROM timesheets')['n'] ?? 0 : 0;
$avgHours = $employeeCount > 0 ? round((float)$totalHours / $employeeCount, 1) : 0;
$payrollTotal = dbTableExists('payroll_runs') ? \DB::fetch('SELECT COALESCE(SUM(net_pay),0) AS n FROM payroll_runs')['n'] ?? 0 : 0;

$iqp = iqpIncome();
$profitEstimate = $iqp['net'] - $expenseTotal - $payrollTotal;   // v15.9: IQP's income (commission less rider bonuses), not the value of sales

$marketplaceEnabled = dbTableExists('product_views');
$topViewedProducts = $marketplaceEnabled ? \DB::fetchAll(
    'SELECT p.name, COUNT(pv.id) AS views FROM product_views pv JOIN products p ON p.id = pv.product_id WHERE p.status = "active" GROUP BY p.id ORDER BY views DESC LIMIT 5'
) : [];

$kpiEnabled = dbTableExists('kpi_metrics');
$kpiCount = $kpiEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM kpi_metrics')['n'] ?? 0 : 0;
$topKpis = $kpiEnabled ? \DB::fetchAll('SELECT metric_name, COALESCE(value_text, CONCAT("₦", value_decimal)) AS value, target_decimal, period FROM kpi_metrics ORDER BY created_at DESC LIMIT 5') : [];

$aiEnabled = function_exists('isClaudeConfigured') && isClaudeConfigured();
$aiInsightsEnabled = dbTableExists('ai_insights');
$aiInsights = $aiInsightsEnabled ? \DB::fetchAll('SELECT module, response, created_at FROM ai_insights ORDER BY created_at DESC LIMIT 4') : [];
$aiHint = $aiEnabled ? 'Claude AI is configured and ready to power marketplace and farm insights.' : 'Claude AI is unavailable. Set CLAUDE_API_KEY and enable PHP cURL.';
$aiStatus = $aiEnabled ? 'Enabled' : 'Unavailable';

$documentsEnabled = dbTableExists('documents');
$documentCount = $documentsEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM documents')['n'] ?? 0 : 0;
$sopEnabled = dbTableExists('sop_documents');
$sopCount = $sopEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM sop_documents')['n'] ?? 0 : 0;
$sopPending = $sopEnabled ? \DB::fetch('SELECT COUNT(*) AS n FROM sop_documents WHERE status = ?',['pending_approval'])['n'] ?? 0 : 0;

?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Business OS — IQP Farms</title>
<meta name="description" content="IQP Farms Business OS dashboard for marketplace performance, operations, finance, inventory and HR."/>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
  body{margin:0;font-family:Segoe UI,Arial,system-ui,sans-serif;background:#F3F5F1;color:#0D4D2C;}
  .page-wrap{max-width:1260px;margin:0 auto;padding:28px 18px 60px;}
  h1{margin:0;font-size:34px;color:#12633A;}
  h2{margin:0 0 14px;color:#0D4D2C;}
  p{margin:0;color:#0D4D2C;line-height:1.8;}
  .intro{margin-bottom:28px;}
  .stats-grid,.module-grid{display:grid;gap:16px;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));}
  .card{background:#F3F5F1;border:1px solid #12633A;border-radius:20px;padding:22px;}
  .card-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;}
  .stat-value{font-size:36px;font-weight:800;color:#12633A;}
  .stat-label{margin-top:8px;font-size:13px;color:#0D4D2C;text-transform:uppercase;letter-spacing:1px;}
  .module-title{font-size:18px;color:#1B1D1A;margin-bottom:12px;}
  .module-desc{color:#0D4D2C;font-size:14px;line-height:1.7;}
  .badge{display:inline-flex;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;background:#E2E6DF;color:#0D4D2C;margin-top:12px;}
  .btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 16px;border-radius:12px;background:#12633A;color:#fff;font-weight:700;text-decoration:none;margin-top:16px;}
  .status-ok{background:#E2E6DF;color:#0D4D2C;}
  .status-missing{background:#E2E6DF;color:#0D4D2C;}
  .section-row{display:flex;flex-wrap:wrap;gap:18px;align-items:flex-start;justify-content:space-between;margin-top:28px;}
  @media(max-width:960px){.section-row,.card-hero{flex-direction:column;}}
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
</head><body>
<?php include __DIR__ . '/partials/top.php'; ?>
<main class="page-wrap">
  <section class="intro">
    <div class="card">
      <div class="card-hero">
        <div>
          <h1>Business OS Dashboard</h1>
          <p>Manage the IQP Farms platform with a single business view of orders, inventory, finance, HR, operations, and KPIs.</p>
        </div>
        <a class="btn" href="operations.php">Go to Operations</a>
      </div>
    </div>
  </section>

  <section class="stats-grid">
    <div class="card"><div class="stat-value"><?= h((string)$ordersCount) ?></div><div class="stat-label">Orders</div><p style="margin-top:12px;">Total recorded orders on the platform.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$productsCount) ?></div><div class="stat-label">Active products</div><p style="margin-top:12px;">Live marketplace listings ready for buyers.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$buyersCount) ?></div><div class="stat-label">Buyers</div><p style="margin-top:12px;">Verified buyers with active registrations.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$suppliersCount) ?></div><div class="stat-label">Suppliers</div><p style="margin-top:12px;">Active farmers and wholesalers on the network.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$crmCount) ?></div><div class="stat-label">CRM contacts</div><p style="margin-top:12px;">Leads, buyers, clients and suppliers tracked in CRM.</p></div>
  </section>

  <section class="stats-grid">
    <div class="card"><div class="stat-value"><?= fmt((float)$revenuePaid) ?></div><div class="stat-label">Sales (paid)</div><p style="margin-top:12px;">What buyers paid. It belongs to the sellers and riders, not IQP.</p></div>
    <div class="card"><div class="stat-value"><?= fmt((float)$iqp['commission']) ?></div><div class="stat-label">IQP commission</div><p style="margin-top:12px;"><?= h((string)\IqpBox\Services\EscrowService::commissionPercent()) ?>% of money released to sellers. ₦<?= number_format($iqp['commission_due'], 2) ?> more to come from escrow.</p></div>
    <div class="card"><div class="stat-value"><?= fmt((float)$iqp['rider_bonuses']) ?></div><div class="stat-label">Rider bonuses paid by IQP</div><p style="margin-top:12px;">Rush-hour, daily-target and boost payments. Riders also earned ₦<?= number_format($iqp['rider_fees'], 2) ?> in fees and ₦<?= number_format($iqp['tips'], 2) ?> in tips (their money).</p></div>
    <div class="card"><div class="stat-value"><?= fmt((float)$expenseTotal) ?></div><div class="stat-label">Expenses</div><p style="margin-top:12px;">Total expenses logged in finance.</p></div>
    <div class="card"><div class="stat-value"><?= fmt((float)$profitEstimate) ?></div><div class="stat-label">Profit estimate</div><p style="margin-top:12px;">IQP commission minus rider bonuses, expenses and payroll.</p></div>
    <div class="card"><div class="stat-value"><?= fmt((float)$cashflow) ?></div><div class="stat-label">Cashflow</div><p style="margin-top:12px;">Net cash movement across ledger entries.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$ordersToday) ?></div><div class="stat-label">Orders today</div><p style="margin-top:12px;">New orders created today.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$ordersPending) ?></div><div class="stat-label">Pending orders</div><p style="margin-top:12px;">Orders still in fulfillment or payment.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$ordersDelivered) ?></div><div class="stat-label">Delivered orders</div><p style="margin-top:12px;">Orders marked as delivered or completed.</p></div>
    <div class="card"><div class="stat-value"><?= h((string)$activeLeads) ?></div><div class="stat-label">Active leads</div><p style="margin-top:12px;">CRM contacts currently classified as leads.</p></div>
  </section>

  <div class="section-row">
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Operations Snapshot</h2>
      <p class="module-desc">Keep logistics moving with tasks, shipments and compliance monitoring.</p>
      <div class="badge <?= $opsEnabled ? 'status-ok' : 'status-missing' ?>"><?= $opsEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($opsEnabled): ?>
        <p style="margin-top:14px;">Open tasks: <?= h((string)$pendingTasks) ?> · Pending shipments: <?= h((string)$pendingShipments) ?> · Active compliance checks: <?= h((string)$pendingCompliance) ?></p>
        <a class="btn" href="operations.php">Open Operations</a>
      <?php else: ?>
        <p style="margin-top:14px;">Import the latest database schema to enable Ops modules.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Finance Pulse</h2>
      <p class="module-desc">Track revenue, invoices, expenses, and financial activity.</p>
      <div class="badge <?= $financeEnabled ? 'status-ok' : 'status-missing' ?>"><?= $financeEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($financeEnabled): ?>
        <p style="margin-top:14px;">Transactions: <?= h((string)$financeTxCount) ?> · Invoices: <?= h((string)$invoiceCount) ?> · Expenses: <?= h((string)$expenseCount) ?></p>
        <a class="btn" href="finance.php">Open Finance</a>
      <?php else: ?>
        <p style="margin-top:14px;">Enable finance schema to start logging cash flow.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Document Management</h2>
      <p class="module-desc">Store policies, contracts, certificates, invoices and business documents securely.</p>
      <div class="badge <?= $documentsEnabled ? 'status-ok' : 'status-missing' ?>"><?= $documentsEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($documentsEnabled): ?>
        <p style="margin-top:14px;">Documents: <?= h((string)$documentCount) ?></p>
        <a class="btn" href="documents.php">Open Documents</a>
      <?php else: ?>
        <p style="margin-top:14px;">Import the latest schema to enable document storage.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>SOP Library</h2>
      <p class="module-desc">Manage SOP categories, versioning, approvals, training and compliance tracking.</p>
      <div class="badge <?= $sopEnabled ? 'status-ok' : 'status-missing' ?>"><?= $sopEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($sopEnabled): ?>
        <p style="margin-top:14px;">SOPs: <?= h((string)$sopCount) ?> · Pending approval: <?= h((string)$sopPending) ?></p>
        <a class="btn" href="sop-library.php">Open SOP Library</a>
      <?php else: ?>
        <p style="margin-top:14px;">Import the latest schema to activate SOP library features.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-row">
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Inventory Health</h2>
      <p class="module-desc">Monitor product stock and warehouse locations.</p>
      <div class="badge <?= $inventoryEnabled ? 'status-ok' : 'status-missing' ?>"><?= $inventoryEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($inventoryEnabled): ?>
        <p style="margin-top:14px;">Locations: <?= h((string)$inventoryLocations) ?> · Low stock products: <?= h((string)$lowStockCount) ?></p>
        <a class="btn" href="inventory.php">Open Inventory</a>
      <?php else: ?>
        <p style="margin-top:14px;">Inventory schema is needed to begin stock tracking.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>HR & Workforce</h2>
      <p class="module-desc">Manage employees, payroll runs, and timesheets.</p>
      <div class="badge <?= $hrEnabled ? 'status-ok' : 'status-missing' ?>"><?= $hrEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($hrEnabled): ?>
        <p style="margin-top:14px;">Employees: <?= h((string)$employeeCount) ?> · Payroll runs: <?= h((string)$payrollCount) ?> · Timesheets: <?= h((string)$timesheetCount) ?></p>
        <p style="margin-top:8px;">Total hours: <?= h((string)$totalHours) ?> · Avg hrs/employee: <?= h((string)$avgHours) ?></p>
        <a class="btn" href="hr.php">Open HR</a>
      <?php else: ?>
        <p style="margin-top:14px;">Import HR schema to start tracking your workforce.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-row">
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Marketplace Metrics</h2>
      <p class="module-desc">Measure product interest, buyer demand, and top performing listings.</p>
      <div class="badge <?= $marketplaceEnabled ? 'status-ok' : 'status-missing' ?>"><?= $marketplaceEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($marketplaceEnabled): ?>
        <?php if (!empty($topViewedProducts)): ?>
          <ul style="margin:16px 0 0 16px;padding:0;list-style:none;color:#0D4D2C;font-size:14px;">
            <?php foreach($topViewedProducts as $prod): ?>
              <li style="margin-bottom:8px;"><strong><?= h($prod['name']) ?></strong> — <?= h((string)$prod['views']) ?> views</li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p style="margin-top:14px;">No product view data has been collected yet.</p>
        <?php endif; ?>
        <a class="btn" href="admin/?section=reports">Open Reports</a>
      <?php else: ?>
        <p style="margin-top:14px;">Enable product view tracking to understand buyer demand and catalog performance.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>AI Insights</h2>
      <p class="module-desc">Use AI to generate marketplace recommendations and farm intelligence.</p>
      <div class="badge <?= $aiEnabled ? 'status-ok' : 'status-missing' ?>"><?= h($aiStatus) ?></div>
      <p style="margin-top:14px;"><?= h($aiHint) ?></p>
      <?php if ($aiInsightsEnabled && !empty($aiInsights)): ?>
        <div style="margin-top:16px;max-height:180px;overflow:auto;">
          <?php foreach ($aiInsights as $insight): ?>
            <div style="margin-bottom:12px;padding:12px;border:1px solid #E2E6DF;border-radius:14px;background:#F3F5F1;">
              <div style="font-size:13px;color:#0D4D2C;margin-bottom:8px;"><strong><?= h($insight['module'] ?: 'AI') ?></strong> · <?= h(date('d M Y',strtotime($insight['created_at']))) ?></div>
              <div style="font-size:14px;line-height:1.6;color:#0D4D2C;"><?php $plain = trim(preg_replace(['/[#*_`>|]+/', '/-{3,}/', '/\s+/'], ['', '', ' '], (string)$insight['response'])); ?><?= h(mb_substr($plain, 0, 180)) ?><?= mb_strlen($plain) > 180 ? '…' : '' ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p style="margin-top:14px;">No AI insight records are available yet.</p>
      <?php endif; ?>
      <a class="btn" href="ai.php">Open AI Tools</a>
    </div>
  </div>

  <div class="section-row">
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Staff Performance</h2>
      <p class="module-desc">Review workforce load, payroll spend, and hours productivity.</p>
      <div class="badge <?= $hrEnabled ? 'status-ok' : 'status-missing' ?>"><?= $hrEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($hrEnabled): ?>
        <p style="margin-top:14px;">Employees: <?= h((string)$employeeCount) ?> · Total hours: <?= h((string)$totalHours) ?> · Avg. hrs/employee: <?= h((string)$avgHours) ?></p>
        <p style="margin-top:8px;">Payroll liability: <?= fmt((float)$payrollTotal) ?></p>
        <a class="btn" href="hr.php">Open HR</a>
      <?php else: ?>
        <p style="margin-top:14px;">Import HR schema to begin tracking employee performance and payroll.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>Farm KPIs</h2>
      <p class="module-desc">Track the most important metrics for farm and marketplace performance.</p>
      <div class="badge <?= $kpiEnabled ? 'status-ok' : 'status-missing' ?>"><?= $kpiEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($kpiEnabled): ?>
        <?php if (!empty($topKpis)): ?>
          <ul style="margin:16px 0 0 16px;padding:0;list-style:none;color:#0D4D2C;font-size:14px;">
            <?php foreach($topKpis as $kpi): ?>
              <li style="margin-bottom:8px;"><strong><?= h($kpi['metric_name']) ?></strong> — <?= h($kpi['value']) ?><?= $kpi['target_decimal'] !== null ? ' / target ' . fmt((float)$kpi['target_decimal']) : '' ?> <span style="color:#5E655C;">(<?= h($kpi['period'] ?: 'current') ?>)</span></li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p style="margin-top:14px;">KPI data exists but no recent metrics are available.</p>
        <?php endif; ?>
        <a class="btn" href="kpi.php">Open KPI Pulse</a>
      <?php else: ?>
        <p style="margin-top:14px;">Activate KPI tracking to centralize farm performance.</p>
      <?php endif; ?>
    </div>
  </div>

  <div class="section-row">
    <div class="card" style="flex:1;min-width:320px;">
      <h2>KPI Pulse</h2>
      <p class="module-desc">Record and review critical business metrics.</p>
      <div class="badge <?= $kpiEnabled ? 'status-ok' : 'status-missing' ?>"><?= $kpiEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($kpiEnabled): ?>
        <p style="margin-top:14px;">KPI metrics captured: <?= h((string)$kpiCount) ?></p>
        <a class="btn" href="kpi.php">Open KPI Pulse</a>
      <?php else: ?>
        <p style="margin-top:14px;">Activate KPI schema to begin recording business metrics.</p>
      <?php endif; ?>
    </div>
    <div class="card" style="flex:1;min-width:320px;">
      <h2>CRM & Leads</h2>
      <p class="module-desc">Track buyers, suppliers and communications in the CRM workspace.</p>
      <div class="badge <?= $crmEnabled ? 'status-ok' : 'status-missing' ?>"><?= $crmEnabled ? 'Enabled' : 'Not installed' ?></div>
      <?php if ($crmEnabled): ?>
        <p style="margin-top:14px;">CRM records: <?= h((string)$crmCount) ?></p>
        <a class="btn" href="crm.php">Open CRM</a>
      <?php else: ?>
        <p style="margin-top:14px;">CRM schema is required to activate lead management.</p>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body></html>
