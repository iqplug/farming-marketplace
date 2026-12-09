<?php
require_once dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';

// Staff only (checkup, December 2026): this page exports every order, payment, CRM contact and staff record.
// It used to check only that someone was signed in, so any buyer could download all orders with names, phones and addresses.
requireAdmin('/admin/login.php');

$inventoryCount = dbTableExists('inventory_adjustments') ? \DB::fetch('SELECT COUNT(*) AS n FROM inventory_adjustments')['n'] ?? 0 : null;
$orderCount = \DB::fetch('SELECT COUNT(*) AS n FROM orders')['n'] ?? 0;
$financeCount = dbTableExists('finance_transactions') ? \DB::fetch('SELECT COUNT(*) AS n FROM finance_transactions')['n'] ?? 0 : null;
$crmCount = dbTableExists('crm_contacts') ? \DB::fetch('SELECT COUNT(*) AS n FROM crm_contacts')['n'] ?? 0 : null;
$staffCount = dbTableExists('employees') ? \DB::fetch('SELECT COUNT(*) AS n FROM employees')['n'] ?? 0 : null;

$excelEntities = [
    'inventory' => [
        'label' => 'Inventory Adjustments',
        'headers' => ['product_id','product_name','change_qty','location_name','reason','notes','created_at'],
        'file' => 'iqp_inventory_template.csv',
    ],
    'orders' => [
        'label' => 'Orders',
        'headers' => ['order_ref','buyer_email','subtotal','shipping_cost','total','status','payment_status','shipping_name','shipping_email','shipping_phone','shipping_addr','notes','created_at'],
        'file' => 'iqp_orders_template.csv',
    ],
    'finance' => [
        'label' => 'Finance Transactions',
        'headers' => ['type','reference','amount','category','description','status','related_order_ref','created_by_email','created_at'],
        'file' => 'iqp_finance_template.csv',
    ],
    'crm' => [
        'label' => 'CRM Contacts',
        'headers' => ['name','company','email','phone','type','pipeline_stage','source','status','created_at'],
        'file' => 'iqp_crm_template.csv',
    ],
    'staff' => [
        'label' => 'Staff / Employees',
        'headers' => ['user_email','user_id','position','department','hire_date','status','manager_email','location','created_at'],
        'file' => 'iqp_staff_template.csv',
    ],
];

$downloadTemplate = preg_replace('/[^a-z_]/', '', $_GET['download_template'] ?? '');
$exportData = preg_replace('/[^a-z_]/', '', $_GET['export_data'] ?? '');

if ($downloadTemplate && isset($excelEntities[$downloadTemplate])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $excelEntities[$downloadTemplate]['file'] . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $excelEntities[$downloadTemplate]['headers']);
    exit;
}

if ($exportData && isset($excelEntities[$exportData])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="iqp_' . $exportData . '_export_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $excelEntities[$exportData]['headers']);

    if ($exportData === 'inventory' && dbTableExists('inventory_adjustments')) {
        $rows = \DB::fetchAll(
            'SELECT a.*, p.name AS product_name, l.name AS location_name
             FROM inventory_adjustments a
             LEFT JOIN products p ON p.id=a.product_id
             LEFT JOIN inventory_locations l ON l.id=a.location_id
             ORDER BY a.created_at DESC'
        );
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['product_id'],
                $row['product_name'],
                $row['change_qty'],
                $row['location_name'],
                $row['reason'],
                $row['notes'],
                $row['created_at'],
            ]);
        }
    }

    if ($exportData === 'orders') {
        $rows = \DB::fetchAll(
            'SELECT o.*, u.email AS buyer_email
             FROM orders o
             LEFT JOIN users u ON u.id=o.buyer_id
             ORDER BY o.created_at DESC'
        );
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['order_ref'],
                $row['buyer_email'],
                $row['subtotal'],
                $row['shipping_cost'],
                $row['total'],
                $row['status'],
                $row['payment_status'],
                $row['shipping_name'],
                $row['shipping_email'],
                $row['shipping_phone'],
                $row['shipping_addr'],
                $row['notes'],
                $row['created_at'],
            ]);
        }
    }

    if ($exportData === 'finance' && dbTableExists('finance_transactions')) {
        $rows = \DB::fetchAll(
            'SELECT ft.*, u.email AS created_by_email, o.order_ref AS related_order_ref
             FROM finance_transactions ft
             LEFT JOIN users u ON u.id=ft.created_by
             LEFT JOIN orders o ON o.id=ft.related_order_id
             ORDER BY ft.created_at DESC'
        );
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['type'],
                $row['reference'],
                $row['amount'],
                $row['category'],
                $row['description'],
                $row['status'],
                $row['related_order_ref'],
                $row['created_by_email'],
                $row['created_at'],
            ]);
        }
    }

    if ($exportData === 'crm' && dbTableExists('crm_contacts')) {
        $rows = \DB::fetchAll('SELECT * FROM crm_contacts ORDER BY created_at DESC');
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['name'],
                $row['company'],
                $row['email'],
                $row['phone'],
                $row['type'],
                $row['pipeline_stage'],
                $row['source'],
                $row['status'],
                $row['created_at'],
            ]);
        }
    }

    if ($exportData === 'staff' && dbTableExists('employees')) {
        $rows = \DB::fetchAll(
            'SELECT e.*, u.email AS user_email, m.email AS manager_email
             FROM employees e
             LEFT JOIN users u ON u.id=e.user_id
             LEFT JOIN users m ON m.id=e.manager_id
             ORDER BY e.created_at DESC'
        );
        foreach ($rows as $row) {
            fputcsv($out, [
                $row['user_email'],
                $row['user_id'],
                $row['position'],
                $row['department'],
                $row['hire_date'],
                $row['status'],
                $row['manager_email'],
                $row['location'],
                $row['created_at'],
            ]);
        }
    }
    exit;
}

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Excel Operations — IQP Farms</title>
  <meta name="description" content="Excel import and export tools for inventory, orders, finance, CRM, and staff data." />
  <style>
    body{margin:0;font-family:'Segoe UI',system-ui,sans-serif;background:#08110b;color:#e3fcec;}
    .page-wrap{max-width:1260px;margin:0 auto;padding:28px 18px 60px;}
    .section-header{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:24px;}
    .section-header h1{margin:0;font-size:32px;color:#22c55e;}
    .section-header p{margin:0;color:#86efac;max-width:760px;}
    .card{background:#06130c;border:1px solid #16442e;border-radius:18px;padding:22px;margin-bottom:20px;}
    .card-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-top:16px;}
    .form-label{display:block;color:#86efac;font-size:13px;margin-bottom:6px;}
    .form-input{width:100%;padding:10px 12px;border-radius:12px;border:1px solid #16442e;background:#04120a;color:#e3fcec;font-size:13px;}
    .form-input:focus{outline:none;border-color:#22c55e;}
    .select { width:100%;padding:10px 12px;border-radius:12px;border:1px solid #16442e;background:#04120a;color:#e3fcec;font-size:13px; }
    .btn{display:inline-flex;align-items:center;justify-content:center;padding:12px 18px;border-radius:14px;background:#12633A;color:#fff;font-weight:700;font-size:14px;border:none;cursor:pointer;text-decoration:none;}
    .btn-secondary{background:#112f1f;color:#86efac;}
    .alert{padding:18px;border-radius:16px;background:#10221a;border:1px solid #16442e;color:#c7f9d1;margin-bottom:20px;}
    .doc-list{margin-left:18px;color:#c7f9d1;}
    .doc-list li{margin-bottom:10px;}
    .doc-list a{color:#93c5fd;}
    /* Checkup (Dec 2026): readable links on the dark page, and focus rings */
    a{color:#93c5fd;} a:focus-visible,.btn:focus-visible{outline:3px solid #fde68a;outline-offset:2px;}
    .site-header,.site-footer{background:#08110b;} .site-header a,.site-footer a,.skip-link{color:#c7f9d1;}
    .site-footer a,.site-header__nav a{display:inline-flex;align-items:center;min-height:28px;padding:2px 6px;}
    @media(max-width:900px){.section-header{align-items:flex-start;}.form-grid{grid-template-columns:1fr;}}
  </style>
</head>
<body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main class="page-wrap">
  <div class="section-header">
    <div>
      <h1>Excel Operations</h1>
      <p>Import and export marketplace datasets for inventory, orders, finance, CRM, and staff using CSV templates that open in Excel.</p>
    </div>
  </div>

  <div class="card" style="margin-bottom:20px;">
    <h2 style="margin-top:0;color:#d1fae5;">Current Data Summary</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:16px;">
      <div style="background:#04120a;border:1px solid #16442e;border-radius:16px;padding:18px;">
        <div style="font-size:14px;color:#86efac;margin-bottom:8px;">Inventory adjustments</div>
        <div style="font-size:28px;font-weight:800;color:#22c55e;"><?= $inventoryCount !== null ? h((string)$inventoryCount) : '—' ?></div>
      </div>
      <div style="background:#04120a;border:1px solid #16442e;border-radius:16px;padding:18px;">
        <div style="font-size:14px;color:#86efac;margin-bottom:8px;">Orders</div>
        <div style="font-size:28px;font-weight:800;color:#22c55e;"><?= h((string)$orderCount) ?></div>
      </div>
      <div style="background:#04120a;border:1px solid #16442e;border-radius:16px;padding:18px;">
        <div style="font-size:14px;color:#86efac;margin-bottom:8px;">Finance records</div>
        <div style="font-size:28px;font-weight:800;color:#22c55e;"><?= $financeCount !== null ? h((string)$financeCount) : '—' ?></div>
      </div>
      <div style="background:#04120a;border:1px solid #16442e;border-radius:16px;padding:18px;">
        <div style="font-size:14px;color:#86efac;margin-bottom:8px;">CRM contacts</div>
        <div style="font-size:28px;font-weight:800;color:#22c55e;"><?= $crmCount !== null ? h((string)$crmCount) : '—' ?></div>
      </div>
      <div style="background:#04120a;border:1px solid #16442e;border-radius:16px;padding:18px;">
        <div style="font-size:14px;color:#86efac;margin-bottom:8px;">Staff records</div>
        <div style="font-size:28px;font-weight:800;color:#22c55e;"><?= $staffCount !== null ? h((string)$staffCount) : '—' ?></div>
      </div>
    </div>
  </div>

  <?php if (!isLoggedIn()): ?>
  <div class="alert">
    <strong>Login required.</strong> Please <a href="/index.html?tab=login" style="color:#93c5fd;">sign in</a> to use the import/export tools.
  </div>
  <?php endif; ?>

  <div class="card-grid">
    <?php foreach ($excelEntities as $key => $entity): ?>
      <div class="card">
        <h2 style="margin-top:0;color:#d1fae5;"><?= h($entity['label']) ?></h2>
        <p style="color:#86efac;line-height:1.7;">Download a ready-made CSV template or export current <?= strtolower($entity['label']) ?> from the system.</p>
        <div style="display:grid;gap:10px;margin-top:16px;">
          <a class="btn btn-secondary" href="import-services.php?download_template=<?= h($key) ?>">Download template</a>
          <a class="btn" href="import-services.php?export_data=<?= h($key) ?>">Export data</a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="card" style="margin-top:20px;">
    <h2 style="margin-top:0;color:#d1fae5;">Import CSV</h2>
    <form method="POST" action="actions/process.php" enctype="multipart/form-data">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="import_excel_csv" />
      <div class="form-grid">
        <label>
          <span class="form-label">Data type</span>
          <select class="select" name="entity">
            <?php foreach ($excelEntities as $key => $entity): ?>
              <option value="<?= h($key) ?>"><?= h($entity['label']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          <span class="form-label">CSV file</span>
          <input class="form-input" type="file" name="csv_file" accept="text/csv,application/csv,text/plain" required />
        </label>
      </div>
      <button type="submit" class="btn" <?= !isLoggedIn() ? 'disabled' : '' ?>>Import CSV</button>
    </form>
  </div>

  <div class="card" style="margin-top:20px;">
    <h2 style="margin-top:0;color:#d1fae5;">Import Services</h2>
    <p style="color:#86efac;line-height:1.7;">International buyers can use IQP Farms Import Services to source verified African agricultural products, manage customs, and organize reliable delivery.</p>
    <h3 style="margin-top:22px;color:#d1fae5;">How we assist buyers</h3>
    <ul class="doc-list">
      <li>Trade guidance for sourcing agricultural products from Africa.</li>
      <li>Customs support, shipping options, and import compliance.</li>
      <li>Dedicated buyer assistance and product quality verification.</li>
    </ul>
  </div>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body>
</html>
