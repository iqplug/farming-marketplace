<?php
require_once __DIR__ . '/../config/helpers.php';
requireAdmin('/admin/login.php');

// == CEO-ONLY GATE: superadmin required ==
if ((auth()['role'] ?? '') !== 'superadmin') {
    flash('error', 'This section is restricted to the CEO account.');
    redirect('/admin/');
}

$hasFinance = dbTableExists('finance_transactions');
$hasExpenses = dbTableExists('finance_expenses');
$hasInvoices = dbTableExists('finance_invoices');
$hasPayouts = dbTableExists('seller_payouts');

$revenue = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status="paid"')['n'] ?? 0;
$unpaid = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status="unpaid"')['n'] ?? 0;
$pendingPayouts = $hasPayouts ? \DB::fetch('SELECT COALESCE(SUM(amount),0) AS n FROM seller_payouts WHERE status IN ("requested","processing")')['n'] ?? 0 : 0;
$transactions = $hasFinance ? \DB::fetchAll('SELECT * FROM finance_transactions ORDER BY created_at DESC LIMIT 10') : [];
$expenses = $hasExpenses ? \DB::fetchAll('SELECT * FROM finance_expenses ORDER BY created_at DESC LIMIT 10') : [];
$invoices = $hasInvoices ? \DB::fetchAll('SELECT * FROM finance_invoices ORDER BY issued_at DESC LIMIT 10') : [];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Finance — IQP Farms</title>
  <meta name="description" content="Financial dashboard for revenue, invoices, payouts, and expenses." />
  <link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
    body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#F3F5F1;color:#0D4D2C;}
    .page-wrap{max-width:1380px;margin:0 auto;padding:28px 18px 60px;}
    .section-header{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:24px;}
    .section-header h1{margin:0;font-size:32px;color:#1B1D1A;}
    .section-header p{margin:0;color:#0D4D2C;max-width:760px;}
    .card{background:#F3F5F1;border:1px solid #12633A;border-radius:18px;padding:22px;margin-bottom:20px;}
    .card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-bottom:24px;}
    .stat{font-size:34px;font-weight:800;color:#12633A;margin-bottom:8px;}
    .label{color:#0D4D2C;font-size:13px;text-transform:uppercase;letter-spacing:1px;}
    table{width:100%;border-collapse:collapse;}
    th,td{padding:14px 12px;border-bottom:1px solid #E2E6DF;font-size:13px;}
    th{color:#0D4D2C;text-align:left;font-weight:700;}
    tr:hover td{background:rgba(18,99,58,0.06);}
    .status-paid{color:#12633A;}
    .status-unpaid{color:#7A5A00;}
    .badge{display:inline-flex;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;}
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:10px 16px;border-radius:12px;background:#12633A;color:#fff;font-weight:700;font-size:13px;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px}
    .form-label{display:block;color:#0D4D2C;font-size:13px;margin-bottom:6px}
    .form-input{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C;font-size:13px}
    .form-input:focus{outline:none;border-color:#12633A}
    .form-large{grid-column:1/-1}
    .form-card{margin-bottom:24px}
    .alert{padding:16px;border-radius:16px;background:#E2E6DF;border:1px solid #12633A;color:#0D4D2C;margin-bottom:20px;}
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
<?php include __DIR__ . '/partials/top.php'; ?>
<main class="page-wrap">
  <div class="section-header">
    <div>
      <h1>Finance Console</h1>
      <p>Review your cash flow, invoice pipeline, payouts, and expense tracking from one financial workspace.</p>
    </div>
    <a href="business.php" class="btn">Back to Business OS</a>
  </div>

  <div class="card-grid">
    <?php $iqp = iqpIncome(); ?>
    <div class="card"><div class="label">IQP commission (income)</div><div class="stat"><?= fmt((float)$iqp['commission']) ?></div><p style="margin:6px 0 0;font-size:14px">₦<?= number_format($iqp['commission_due'], 2) ?> more to come from escrow</p></div>
    <div class="card"><div class="label">Rider bonuses (IQP cost)</div><div class="stat"><?= fmt((float)$iqp['rider_bonuses']) ?></div></div>
    <div class="card"><div class="label">Sales paid (sellers' money)</div><div class="stat"><?= fmt((float)$revenue) ?></div></div>
    <div class="card"><div class="label">Unpaid Orders</div><div class="stat"><?= fmt((float)$unpaid) ?></div></div>
    <div class="card"><div class="label">Pending Seller Payouts</div><div class="stat"><?= fmt((float)$pendingPayouts) ?></div></div>
  </div>

  <?php if ($hasFinance): ?>
  <div class="card form-card">
    <h2>Quick Finance Entry</h2>
    <form method="POST" action="/actions/process.php">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="create_finance_transaction" />
      <div class="form-grid">
        <div>
          <label class="form-label" for="type">Type</label>
          <select class="form-input" id="type" name="type">
            <option value="income">Income</option>
            <option value="expense">Expense</option>
            <option value="transfer">Transfer</option>
          </select>
        </div>
        <div>
          <label class="form-label" for="amount">Amount</label>
          <input class="form-input" id="amount" type="number" name="amount" step="0.01" value="0.00" />
        </div>
        <div>
          <label class="form-label" for="category">Category</label>
          <input class="form-input" id="category" type="text" name="category" placeholder="Sales, shipping, inventory" />
        </div>
        <div>
          <label class="form-label" for="reference">Reference</label>
          <input class="form-input" id="reference" type="text" name="reference" placeholder="Invoice #, order ref" />
        </div>
        <div class="form-large">
          <label class="form-label" for="description">Description</label>
          <textarea class="form-input" id="description" name="description" rows="3" placeholder="Optional details"></textarea>
        </div>
      </div>
      <button type="submit" class="btn">Record Transaction</button>
    </form>
  </div>
  <?php endif; ?>

  <?php if ($hasInvoices): ?>
  <div class="card">
    <h2>Recent Invoices</h2>
    <table>
      <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Due</th></tr></thead>
      <tbody>
        <?php if (empty($invoices)): ?>
          <tr><td colspan="4" style="color:#5E655C;">No invoices available.</td></tr>
        <?php else: foreach ($invoices as $invoice): ?>
          <tr>
            <td><?= h($invoice['invoice_no']) ?></td>
            <td><?= fmt((float)$invoice['amount_due']) ?></td>
            <td><span class="badge <?= $invoice['status'] === 'paid' ? 'status-paid' : 'status-unpaid' ?>"><?= h(ucfirst($invoice['status'])) ?></span></td>
            <td><?= h($invoice['due_date'] ?? '-') ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($hasExpenses): ?>
  <div class="card">
    <h2>Recent Expenses</h2>
    <table>
      <thead><tr><th>Vendor</th><th>Category</th><th>Amount</th><th>Status</th></tr></thead>
      <tbody>
        <?php if (empty($expenses)): ?>
          <tr><td colspan="4" style="color:#5E655C;">No expenses recorded.</td></tr>
        <?php else: foreach ($expenses as $expense): ?>
          <tr>
            <td><?= h($expense['vendor']) ?></td>
            <td><?= h($expense['category']) ?></td>
            <td><?= fmt((float)$expense['amount']) ?></td>
            <td><?= h(ucfirst($expense['status'])) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($hasFinance): ?>
  <div class="card">
    <h2>Ledger Transactions</h2>
    <table>
      <thead><tr><th>Reference</th><th>Type</th><th>Amount</th><th>Category</th><th>Recorded</th></tr></thead>
      <tbody>
        <?php if (empty($transactions)): ?>
          <tr><td colspan="5" style="color:#5E655C;">No transactions recorded.</td></tr>
        <?php else: foreach ($transactions as $txn): ?>
          <tr>
            <td><?= h($txn['reference'] ?? '—') ?></td>
            <td><?= h(ucfirst($txn['type'])) ?></td>
            <td><?= fmt((float)$txn['amount']) ?></td>
            <td><?= h($txn['category'] ?? 'General') ?></td>
            <td><?= h(date('d M Y', strtotime($txn['created_at']))) ?></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div class="alert">Financial modules are not yet available. Import the latest <code>database/schema.sql</code> to enable transaction, invoice, and expense tracking.</div>
  <?php endif; ?>
</main>
<?php include __DIR__ . '/../partials/floating_icons.php'; ?>
</body>
</html>
