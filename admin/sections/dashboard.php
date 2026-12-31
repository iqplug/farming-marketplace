<?php
// Admin section: dashboard (included by admin/index.php; shares its variables)
    ?>
    <div class="page-title">📊 Dashboard</div>
    <?php
      // v15.24: the glass layout. Four KPI tiles (30 days, change on the 30 before, a small trend line), the sales
      // chart (Sales or Orders, by day), and Today (sales against an average day, the figures, sales by hour).
      $tr = (new \IqpBox\Repositories\DashboardStatsRepository())->trend(30);
      $naira = static fn($v) => '₦' . number_format((float)$v, 0);
      $spark = static function (array $v, string $color): string {
          $n = count($v); if ($n < 2) return '';
          $max = max($v) ?: 1; $pts = [];
          foreach ($v as $i => $x) $pts[] = round($i / ($n - 1) * 96, 1) . ',' . round(36 - $x / $max * 32, 1);
          return '<svg class="gk-spark" viewBox="0 0 96 38" aria-hidden="true"><polyline fill="none" stroke="' . $color . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" points="' . implode(' ', $pts) . '"/></svg>';
      };
      $delta = static function ($c): string {
          if ($c === null) return '<span class="gk-delta gk-new">new</span>';
          $up = $c >= 0;
          return '<span class="gk-delta ' . ($up ? 'gk-up' : 'gk-down') . '">' . ($up ? '▲ ' : '▼ ') . h(rtrim(rtrim(number_format(abs($c), 1), '0'), '.')) . '%</span>';
      };
      $tiles = [
          ['Sales (paid)', $naira($tr['sales']['total']), $tr['sales'], '🧾', '#12633A'],
          ['Orders', number_format($tr['orders']['total']), $tr['orders'], '📦', '#1F5FA8'],
          ['New sign-ups', number_format($tr['signups']['total']), $tr['signups'], '👥', '#7A5A00'],
          ['Product views', number_format($tr['views']['total']), $tr['views'], '👁', '#5B2C91'],
      ];
      $todaySales = (float)end($tr['sales']['series']); $avgDay = $tr['sales']['total'] / 30;
      $share = $avgDay > 0 ? min(1.5, $todaySales / $avgDay) : 0;
      $hours = $tr['hours']; $hMax = max($hours) ?: 1;
    ?>
    <div class="gk-tiles">
      <?php foreach ($tiles as [$lbl, $val, $t, $icon, $color]): ?>
      <div class="gk-card gk-tile">
        <div class="gk-row"><span class="gk-ico" style="--c:<?= $color ?>"><?= $icon ?></span><span class="gk-label"><?= h($lbl) ?></span><?= $delta($t['change']) ?></div>
        <div class="gk-row gk-bottom">
          <div><div class="gk-num"><?= h($val) ?></div><div class="gk-note">last 30 days, against the 30 before</div></div>
          <?= $spark($t['series'], $color) ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <div class="gk-pair">
      <div class="gk-card">
        <div class="gk-head">
          <div><div class="gk-title" id="gkTrendTitle">Sales</div><div class="gk-note">Last 30 days · by day</div></div>
          <div class="gk-seg" role="group" aria-label="Show">
            <button type="button" class="on" data-gk-trend="0" aria-pressed="true">Sales</button>
            <button type="button" data-gk-trend="1" aria-pressed="false">Orders</button>
          </div>
        </div>
        <?php if ($tr['sales']['total'] > 0 || $tr['orders']['total'] > 0): ?>
          <canvas id="chTrend" height="120" aria-label="Sales and orders by day, last 30 days"></canvas>
        <?php else: ?><p class="empty">No orders in the last 30 days yet. This chart fills in as orders come in.</p><?php endif; ?>
      </div>
      <div class="gk-card gk-today">
        <div class="gk-head"><div><div class="gk-title">Today</div><div class="gk-note"><?= h(date('l, j F')) ?></div></div><span class="gk-live"><i></i>Live</span></div>
        <div class="gk-row gk-today-row">
          <div class="gk-ring" style="--p:<?= round(min(1, $share) * 100) ?>" role="img" aria-label="<?= round($share * 100) ?>% of an average day's sales">
            <div><b><?= round($share * 100) ?>%</b><span>of an average day</span></div>
          </div>
          <div class="gk-figs">
            <div><span><i style="background:#12633A"></i>Sales</span><b><?= h($naira($todaySales)) ?></b></div>
            <div><span><i style="background:#1F5FA8"></i>Orders</span><b><?= h(number_format((float)end($tr['orders']['series']))) ?></b></div>
            <div><span><i style="background:#7A5A00"></i>Sign-ups</span><b><?= h(number_format((float)end($tr['signups']['series']))) ?></b></div>
            <div><span><i style="background:#5B2C91"></i>Views</span><b><?= h(number_format((float)end($tr['views']['series']))) ?></b></div>
          </div>
        </div>
        <div class="gk-row gk-hours-head"><span class="gk-note">Sales by hour</span><span class="gk-note">00:00 – now</span></div>
        <div class="gk-hours" aria-hidden="true">
          <?php for ($i = 0; $i < 24; $i++): $past = $i <= $tr['hour_now']; ?>
            <span class="<?= $past ? ($i === $tr['hour_now'] ? 'now' : 'past') : '' ?>" style="height:<?= $past ? max(8, round($hours[$i] / $hMax * 100)) : 12 ?>%" title="<?= sprintf('%02d:00', $i) ?> · <?= h($naira($hours[$i])) ?>"></span>
          <?php endfor; ?>
        </div>
      </div>
    </div>

    <details class="gk-more">
      <summary>More figures: users, farmers, listings, commission, subscribers</summary>
    <!-- KPI Stats -->
    <div class="stat-grid">
      <?php foreach([
        ['Active Users',      $stats['users'],        '👥', '#1F5FA8', ''],
        ['Active Farmers',    $stats['farmers'],       '👨‍🌾','#12633A',''],
        ['Live Products',     $stats['products'],      '🌿', '#12633A', $stats['pending'].' pending'],
        ['Total Orders',      $stats['orders'],        '📦', '#5B2C91', $stats['orders_today'].' today'],
        ['Sales (paid)',      '₦'.number_format($stats['revenue'],0),'🧾','#12633A','what buyers paid'],
        ['IQP commission',    '₦'.number_format($stats['commission'] ?? 0,2),'💰','#7A5A00',rtrim(rtrim(number_format($stats['commission_percent'] ?? 1,2),'0'),'.').'% of money released to sellers'],
        ['Commission to come','₦'.number_format($stats['commission_due'] ?? 0,2),'⏳','#5B2C91','on money still in escrow'],
        ['Subscribers',       $stats['subscribers'],   '📧', '#C8341C', ''],
        ['Page Views Today',  $stats['views_today'],   '👁',  '#1F5FA8', ''],
      ] as [$lbl,$val,$icon,$color,$sub]): ?>
      <div class="stat-card">
        <div style="font-size:28px;margin-bottom:6px"><?=$icon?></div>
        <div class="stat-val" style="color:<?=$color?>"><?=$val?></div>
        <div class="stat-lbl"><?=$lbl?></div>
        <?php if($sub): ?><div class="stat-sub"><?=h($sub)?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    </details>
    <?php
      // Charts — each query independently guarded so schema drift can't 500 the dashboard.
      $chRevLabels=[]; $chRevData=[]; $chStatusLabels=[]; $chStatusData=[]; $chTopLabels=[]; $chTopData=[];
      try {
        $chRevRows = \DB::fetchAll("SELECT DATE_FORMAT(created_at,'%b') AS m, SUM(total) AS rev FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 6 MONTH) AND status NOT IN ('cancelled','refunded') GROUP BY YEAR(created_at),MONTH(created_at) ORDER BY YEAR(created_at),MONTH(created_at)");
        $chRevLabels = array_column($chRevRows,'m'); $chRevData = array_map('floatval', array_column($chRevRows,'rev'));
      } catch (\Throwable $e) { error_log('chart revenue: '.$e->getMessage()); }
      try {
        $chStatusRows = \DB::fetchAll("SELECT status, COUNT(*) AS n FROM orders GROUP BY status");
        $chStatusLabels = array_column($chStatusRows,'status'); $chStatusData = array_map('intval', array_column($chStatusRows,'n'));
      } catch (\Throwable $e) { error_log('chart status: '.$e->getMessage()); }
      try {
        $chTopRows = \DB::fetchAll("SELECT p.name, SUM(oi.qty) AS sold FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN orders o ON o.id=oi.order_id WHERE o.status NOT IN ('cancelled','refunded') GROUP BY p.id ORDER BY sold DESC LIMIT 5");
        $chTopLabels = array_map(fn($r)=>mb_strimwidth((string)$r['name'],0,18,'…'), $chTopRows); $chTopData = array_map('intval', array_column($chTopRows,'sold'));
      } catch (\Throwable $e) { error_log('chart top: '.$e->getMessage()); }
    ?>
    <div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;margin-bottom:24px" class="admin-charts">
      <div class="card" style="padding:20px"><h3 style="color:#1B1D1A;font-weight:700;margin-bottom:14px;font-size:15px">💰 Revenue — Last 6 Months</h3><?php if (array_sum($chRevData ?? []) > 0): ?><canvas id="chRevenue" height="120"></canvas><?php else: ?><p class="empty">No paid orders in the last 6 months yet. This chart fills in as orders are paid.</p><?php endif; ?></div>
      <div class="card" style="padding:20px"><h3 style="color:#1B1D1A;font-weight:700;margin-bottom:14px;font-size:15px">📦 Orders by Status</h3><?php if (!empty($chStatusData)): ?><canvas id="chStatus" height="150"></canvas><?php else: ?><p class="empty">No orders yet.</p><?php endif; ?></div>
    </div>
    <div class="card" style="padding:20px;margin-bottom:24px"><h3 style="color:#1B1D1A;font-weight:700;margin-bottom:14px;font-size:15px">🏆 Top 5 Products by Units Sold</h3><?php if (array_sum($chTopData ?? []) > 0): ?><canvas id="chTop" height="70"></canvas><?php else: ?><p class="empty">No products sold yet.</p><?php endif; ?></div>
    <?php // v15.13: chart data only (no inline script); assets/js/admin-ui.js draws the charts
    $__charts = [
      'chRevenue' => ['type' => 'line', 'data' => ['labels' => $chRevLabels ?: ['No data'], 'datasets' => [['label' => 'Revenue', 'data' => $chRevData ?: [0], 'borderColor' => '#12633A', 'backgroundColor' => 'rgba(18,99,58,.12)', 'fill' => true, 'tension' => .35, 'borderWidth' => 2, 'pointRadius' => 3]]],
                      'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['naira' => true]]]]],
      'chStatus' => ['type' => 'doughnut', 'data' => ['labels' => $chStatusLabels ?: ['No orders'], 'datasets' => [['data' => $chStatusData ?: [1], 'backgroundColor' => ['#12633A', '#1F5FA8', '#7A5A00', '#5B2C91', '#C8341C', '#1F5FA8', '#C8341C'], 'borderWidth' => 0]]],
                     'options' => ['plugins' => ['legend' => ['position' => 'bottom', 'labels' => ['padding' => 12, 'font' => ['size' => 11]]]], 'cutout' => '62%']],
      'chTop' => ['type' => 'bar', 'data' => ['labels' => $chTopLabels ?: ['No sales'], 'datasets' => [['label' => 'Units sold', 'data' => $chTopData ?: [0], 'backgroundColor' => '#12633A', 'borderRadius' => 6, 'barThickness' => 34]]],
                  'options' => ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['beginAtZero' => true]]]],
      'chTrend' => ['type' => 'line', 'data' => ['labels' => $tr['labels'], 'datasets' => [
                      ['label' => 'Sales', 'data' => $tr['sales']['series'], 'borderColor' => '#12633A', 'backgroundColor' => 'rgba(18,99,58,.12)', 'fill' => true, 'tension' => .35, 'borderWidth' => 2, 'pointRadius' => 0, 'pointHoverRadius' => 4],
                      ['label' => 'Orders', 'data' => $tr['orders']['series'], 'borderColor' => '#1F5FA8', 'backgroundColor' => 'rgba(31,95,168,.12)', 'fill' => true, 'tension' => .35, 'borderWidth' => 2, 'pointRadius' => 0, 'pointHoverRadius' => 4, 'hidden' => true]]],
                    'options' => ['interaction' => ['mode' => 'index', 'intersect' => false], 'plugins' => ['legend' => ['display' => false]], 'scales' => ['x' => ['grid' => ['display' => false], 'ticks' => ['maxTicksLimit' => 6]], 'y' => ['beginAtZero' => true, 'ticks' => ['naira' => true]]]]],
    ]; ?>
    <script type="application/json" id="adm-charts"><?= json_encode($__charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>


    <div class="card" style="padding:18px;margin-bottom:20px;background:#F3F5F1;border:1px solid #E2E6DF">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <div style="display:flex;flex-direction:column;gap:6px">
          <span style="font-weight:700;color:#1B1D1A">Business summary</span>
          <span style="color:#0D4D2C;font-size:13px;max-width:680px">Orders, money and sales leads at a glance.</span>
        </div>
        <?php if ((auth()['role'] ?? '') === 'superadmin'): ?><a href="business.php" class="btn btn-blue btn-sm">Open Business OS</a><?php endif; ?>
      </div>
      <div class="stat-grid">
        <?php foreach([
          ['Orders', $phase18['orders_total'], '📦', '#12633A'],
          ['Active products', $phase18['active_products'], '🌿', '#12633A'],
          ['Buyers', $phase18['buyers'], '👥', '#1F5FA8'],
          ['Suppliers', $phase18['suppliers'], '🧑‍🌾', '#12633A'],
          ['CRM contacts', $phase18['crm_contacts'], '🧾', '#7A5A00'],
          ['Sales (paid)', '₦'.number_format($phase18['paid_revenue'],0), '🧾', '#12633A'],
          ['IQP commission', '₦'.number_format($stats['commission'] ?? 0,0), '💰', '#7A5A00'],
          ['Expenses', '₦'.number_format($phase18['expenses'],0), '📉', '#C8341C'],
          ['Profit estimate', '₦'.number_format($phase18['profit_estimate'],0), '📈', '#7A5A00'],
          ['Cashflow', '₦'.number_format($phase18['cashflow'],0), '💵', '#1F5FA8'],
          ['Orders today', $phase18['orders_today'], '⏱', '#12633A'],
          ['Pending orders', $phase18['orders_pending'], '⚠️', '#7A5A00'],
          ['Delivered orders', $phase18['orders_delivered'], '✅', '#12633A'],
          ['Active leads', $phase18['active_leads'], '📌', '#5B2C91'],
        ] as [$lbl,$val,$icon,$color]): ?>
          <div class="stat-card">
            <div style="font-size:28px;margin-bottom:6px"><?=$icon?></div>
            <div class="stat-val" style="color:<?=$color?>"><?=h((string)$val)?></div>
            <div class="stat-lbl"><?=h($lbl)?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card" style="padding:18px;margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <span style="font-weight:700;color:#1B1D1A">🩺 System Health (Advanced Marketplace)</span>
        <span class="badge <?=$advancedReady?'badge-green':'badge-red'?>"><?=$advancedReady?'READY':'SCHEMA MISSING'?></span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px">
        <?php foreach($advancedHealth as $tbl=>$ok): ?>
          <div style="background:#F3F5F1;border:1px solid <?=$ok?'#E2E6DF':'#FBEAE6'?>;border-radius:10px;padding:8px 10px;font-size:12px;display:flex;justify-content:space-between;align-items:center">
            <span style="color:#0D4D2C"><?=h($tbl)?></span>
            <span style="color:<?=$ok?'#12633A':'#C8341C'?>;font-weight:700"><?=$ok?'OK':'MISSING'?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if(!$advancedReady): ?>
        <div style="margin-top:10px;color:#8A220F;font-size:12px">
          Import latest <code>iqp-schema.sql</code> to enable RFQ, offers, escrow, disputes, and payouts.
        </div>
      <?php endif; ?>
    </div>

    <div class="card" style="padding:18px;margin-bottom:20px;background:#F3F5F1;border:1px solid #E2E6DF">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <span style="font-weight:700;color:#1B1D1A">🤖 AI Integration</span>
        <span class="badge <?=$aiReady?'badge-green':'badge-red'?>"><?=$aiReady?'CONNECTED':'NOT CONNECTED'?></span>
      </div>
      <div style="color:#0D4D2C;font-size:13px;line-height:1.5">
        <?= $aiReady
            ? 'Claude is configured and ready to generate marketplace copy and seller strategy.'
            : 'Claude AI is not currently available. Add ANTHROPIC_API_KEY to the .env file outside public_html and make sure the PHP cURL extension is on.' ?>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">
      <!-- Recent Orders -->
      <div class="card" style="overflow:hidden">
        <div style="padding:16px 18px;border-bottom:1px solid #E2E6DF;display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:700;color:#1B1D1A">Recent Orders</span>
          <a href="?section=orders" style="color:#12633A;font-size:12px">View All →</a>
        </div>
        <table>
          <thead><tr><th>Ref</th><th>Buyer</th><th>Total</th><th>Status</th></tr></thead>
          <tbody>
          <?php
          $recentOrders = \DB::fetchAll('SELECT o.order_ref,u.name AS buyer,o.total,o.status,o.created_at FROM orders o JOIN users u ON u.id=o.buyer_id ORDER BY o.created_at DESC LIMIT 6');
          foreach($recentOrders as $o):
            $bc=match($o['status']){'delivered'=>'badge-green','cancelled','refunded'=>'badge-red','shipped'=>'badge-blue',default=>'badge-yellow'};
          ?>
          <tr>
            <td style="color:#12633A;font-weight:700;font-size:12px"><?=h($o['order_ref'])?></td>
            <td><?=h(mb_substr($o['buyer'],0,16))?></td>
            <td style="font-weight:700">₦<?=number_format($o['total'],0)?></td>
            <td><span class="badge <?=$bc?>"><?=ucfirst($o['status'])?></span></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Top Products by views -->
      <div class="card" style="overflow:hidden">
        <div style="padding:16px 18px;border-bottom:1px solid #E2E6DF;display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:700;color:#1B1D1A">Top Products (7 days)</span>
          <a href="?section=reports" style="color:#12633A;font-size:12px">Reports →</a>
        </div>
        <?php
        $topProds = [];
        try {
            $topProds = \DB::fetchAll('SELECT p.name,p.price,p.unit,COUNT(pv.id) AS views FROM product_views pv JOIN products p ON p.id=pv.product_id WHERE pv.viewed_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) AND p.status="active" GROUP BY p.id ORDER BY views DESC LIMIT 6');
        } catch (\Throwable $e) {
            error_log('top products widget: '.$e->getMessage());
            try { $topProds = \DB::fetchAll('SELECT name,price,unit,0 AS views FROM products WHERE status="active" ORDER BY created_at DESC LIMIT 6'); }
            catch (\Throwable $e2) { $topProds = []; }
        }
        ?>
        <table>
          <thead><tr><th>Product</th><th>Price</th><th>Views</th></tr></thead>
          <tbody>
          <?php foreach($topProds as $p): ?>
          <tr>
            <td style="color:#1B1D1A;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($p['name'])?></td>
            <td>₦<?=number_format($p['price'],0)?></td>
            <td style="color:#12633A;font-weight:700"><?=$p['views']?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pending Products -->
    <?php
    $pendingProds = \DB::fetchAll('SELECT p.id,p.name,p.price,p.unit,p.origin,p.badge,c.name AS cat,u.name AS seller,p.created_at FROM products p JOIN categories c ON c.id=p.category_id JOIN users u ON u.id=p.seller_id WHERE p.status="pending" ORDER BY p.created_at ASC LIMIT 10');
    if(!empty($pendingProds)):
    ?>
    <div class="card" style="overflow:hidden;margin-bottom:20px">
      <div style="padding:16px 18px;border-bottom:1px solid #E2E6DF">
        <span style="font-weight:700;color:#1B1D1A">⏳ Pending Product Approvals (<?=count($pendingProds)?>)</span>
      </div>
      <table>
        <thead><tr><th>Product</th><th>Category</th><th>Seller</th><th>Price</th><th>Submitted</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($pendingProds as $p): ?>
        <tr>
          <td style="font-weight:600;color:#1B1D1A;max-width:160px"><?=h($p['name'])?></td>
          <td style="color:#5E655C"><?=h($p['cat'])?></td>
          <td style="color:#0D4D2C"><?=h($p['seller'])?></td>
          <td>₦<?=number_format($p['price'],0)?>/<?=h($p['unit'])?></td>
          <td style="color:#5E655C;font-size:13px"><?=date('d M Y H:i',strtotime($p['created_at']))?></td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <?php if ((float)$p['price'] <= 0): ?><a class="btn btn-green btn-sm" href="?section=products&s=pricing">🏷️ Set price</a><?php else: ?>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="active"/><button class="btn btn-green btn-sm">✓ Approve</button></form>
              <?php endif; ?>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="rejected"/><button class="btn btn-red btn-sm">✕ Reject</button></form>
              <a href="<?= SITE_URL ?>/products.php?p=<?=$p['id']?>" target="_blank" class="btn btn-gray btn-sm">👁 View</a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <!-- New Enquiries -->
    <?php if($stats['enquiries']>0):
      $newEnq = \DB::fetchAll("SELECT * FROM enquiries WHERE status='new' ORDER BY created_at DESC LIMIT 4");
    ?>
    <div class="card" style="overflow:hidden">
      <div style="padding:16px 18px;border-bottom:1px solid #E2E6DF;display:flex;justify-content:space-between">
        <span style="font-weight:700;color:#1B1D1A">📬 New Enquiries</span>
        <a href="?section=enquiries" style="color:#12633A;font-size:12px">View All →</a>
      </div>
      <table>
        <thead><tr><th>Name</th><th>Email</th><th>Subject</th><th>Date</th><th></th></tr></thead>
        <tbody>
        <?php foreach($newEnq as $e): ?>
        <tr>
          <td style="font-weight:600"><?=h($e['name'])?></td>
          <td><a href="mailto:<?=h($e['email'])?>" style="color:#12633A"><?=h($e['email'])?></a></td>
          <td style="color:#5E655C;max-width:180px"><?=h(mb_substr($e['subject']?:$e['message'],0,50))?>…</td>
          <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M H:i',strtotime($e['created_at']))?></td>
          <td>
            <form method="POST" style="display:inline"><?=csrfField()?><input type="hidden" name="act" value="mark_enquiry_read"/><input type="hidden" name="eid" value="<?=$e['id']?>"/><button class="btn btn-blue btn-sm">Mark Read</button></form>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php
