<?php
// Admin section: finance (included by admin/index.php; shares its variables)
      $hasFinance = dbTableExists('finance_transactions');
      $hasInvoices = dbTableExists('finance_invoices');
      $hasExpenses = dbTableExists('finance_expenses');
      $hasPayouts = dbTableExists('seller_payouts');
      $revenue = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status="paid"')['n'] ?? 0;
      $unpaid = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status="unpaid"')['n'] ?? 0;
      $pendingPayouts = $hasPayouts ? \DB::fetch('SELECT COALESCE(SUM(amount),0) AS n FROM seller_payouts WHERE status IN ("requested","processing")')['n'] ?? 0 : 0;
      $recentTx = $hasFinance ? \DB::fetchAll('SELECT type,reference,amount,category,status,created_at FROM finance_transactions ORDER BY created_at DESC LIMIT 12') : [];
      $recentInv = $hasInvoices ? \DB::fetchAll('SELECT invoice_no,amount_due,status,due_date FROM finance_invoices ORDER BY issued_at DESC LIMIT 10') : [];
    ?>
    <div class="page-title">💰 Finance</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$revenue) ?></div><div class="stat-lbl">Paid revenue</div></div>
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$unpaid) ?></div><div class="stat-lbl">Unpaid orders</div></div>
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$pendingPayouts) ?></div><div class="stat-lbl">Pending payouts</div></div>
      <div class="stat-card"><div class="stat-val"><?= $hasFinance ? 'Enabled' : 'Unavailable' ?></div><div class="stat-lbl">Finance module</div></div>
    </div>
    <?php if ($hasFinance || $hasInvoices || $hasExpenses): ?>
    <div class="card" style="margin-bottom:20px;overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#1B1D1A">Recent Finance Transactions</span><a href="../admin/finance.php" class="btn btn-blue btn-sm">Open Finance</a></div>
      <table>
        <thead><tr><th>Reference</th><th>Type</th><th>Amount</th><th>Category</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (empty($recentTx)): ?>
            <tr><td colspan="5" style="color:#5E655C">No finance transactions recorded.</td></tr>
          <?php else: foreach ($recentTx as $txn): ?>
            <tr>
              <td><?= h($txn['reference'] ?? '—') ?></td>
              <td><?= h(ucfirst($txn['type'])) ?></td>
              <td><?= fmt((float)$txn['amount']) ?></td>
              <td><?= h($txn['category'] ?? 'General') ?></td>
              <td><?= h(ucfirst($txn['status'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($hasInvoices): ?>
    <div class="card" style="overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#1B1D1A">Recent Invoices</span></div>
      <table>
        <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Due</th></tr></thead>
        <tbody>
          <?php if (empty($recentInv)): ?>
            <tr><td colspan="4" style="color:#5E655C">No invoices available.</td></tr>
          <?php else: foreach ($recentInv as $inv): ?>
            <tr>
              <td><?= h($inv['invoice_no']) ?></td>
              <td><?= fmt((float)$inv['amount_due']) ?></td>
              <td><?= h(ucfirst($inv['status'])) ?></td>
              <td><?= h($inv['due_date'] ?: '-') ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="flash flash-error">Finance modules are unavailable. Import the latest database schema to enable finance tracking.</div>
    <?php endif; ?>

    <?php
