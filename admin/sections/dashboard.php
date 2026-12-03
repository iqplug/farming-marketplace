<?php
// Admin section: dashboard (included by admin/index.php; shares its variables)
    ?>
    <div class="page-title">📊 Dashboard</div>

    <!-- KPI Stats -->
    <div class="stat-grid">
      <?php foreach([
        ['Active Users',      $stats['users'],        '👥', '#1F5FA8', ''],
        ['Active Farmers',    $stats['farmers'],       '👨‍🌾','#12633A',''],
        ['Live Products',     $stats['products'],      '🌿', '#12633A', $stats['pending'].' pending'],
        ['Total Orders',      $stats['orders'],        '📦', '#5B2C91', $stats['orders_today'].' today'],
        ['Revenue (paid)',    '₦'.number_format($stats['revenue'],0),'💰','#12633A',''],
        ['Revenue (all)',     '₦'.number_format($stats['revenue_all'],0),'💵','#7A5A00',''],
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
    <script>
    window.addEventListener('load', function(){
      if (typeof Chart === 'undefined') return;
      Chart.defaults.color='#0D4D2C'; Chart.defaults.borderColor='rgba(22,101,52,.25)'; Chart.defaults.font.family='inherit';
      var mk=function(id,cfg){var el=document.getElementById(id); if(el) new Chart(el,cfg);};
      mk('chRevenue',{type:'line',data:{labels:<?= json_encode($chRevLabels ?: ['No data'], JSON_HEX_TAG | JSON_HEX_AMP) ?>,datasets:[{label:'Revenue',data:<?= json_encode($chRevData ?: [0], JSON_HEX_TAG | JSON_HEX_AMP) ?>,borderColor:'#12633A',backgroundColor:'rgba(18,99,58,.12)',fill:true,tension:.35,borderWidth:2,pointRadius:3}]},options:{plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{callback:v=>'₦'+Number(v).toLocaleString()}}}}});
      mk('chStatus',{type:'doughnut',data:{labels:<?= json_encode($chStatusLabels ?: ['No orders'], JSON_HEX_TAG | JSON_HEX_AMP) ?>,datasets:[{data:<?= json_encode($chStatusData ?: [1], JSON_HEX_TAG | JSON_HEX_AMP) ?>,backgroundColor:['#12633A','#1F5FA8','#7A5A00','#5B2C91','#C8341C','#1F5FA8','#C8341C'],borderWidth:0}]},options:{plugins:{legend:{position:'bottom',labels:{padding:12,font:{size:11}}}},cutout:'62%'}});
      mk('chTop',{type:'bar',data:{labels:<?= json_encode($chTopLabels ?: ['No sales'], JSON_HEX_TAG | JSON_HEX_AMP) ?>,datasets:[{label:'Units sold',data:<?= json_encode($chTopData ?: [0], JSON_HEX_TAG | JSON_HEX_AMP) ?>,backgroundColor:'#12633A',borderRadius:6,barThickness:34}]},options:{indexAxis:'y',plugins:{legend:{display:false}},scales:{x:{beginAtZero:true}}}});
    });
    </script>


    <div class="card" style="padding:18px;margin-bottom:20px;background:#F3F5F1;border:1px solid #E2E6DF">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <div style="display:flex;flex-direction:column;gap:6px">
          <span style="font-weight:700;color:#1B1D1A">Phase 18 Business OS Summary</span>
          <span style="color:#0D4D2C;font-size:13px;max-width:680px">The same owner business dashboard metrics are now surfaced in admin so the executive team can see orders, revenue, CRM and operations status directly from the admin home screen.</span>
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
          ['Paid revenue', '₦'.number_format($phase18['paid_revenue'],0), '💰', '#12633A'],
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

    <div class="card" style="padding:18px;margin-bottom:20px;background:#F3F5F1;border:1px solid #1F5FA8">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px">
        <div>
          <span style="font-weight:700;color:#1B1D1A">Phase 19 — SEO, Security & Performance</span>
          <div style="color:#1B1D1A;font-size:13px;line-height:1.6;max-width:700px;margin-top:8px">Prepare the next phase by auditing metadata, Open Graph tags, robots/sitemap coverage, session security, CSRF protection, XSS/SQL hardening, file validation, and front-end caching.</div>
        </div>
        <span class="badge badge-blue">Next up</span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">
        <span class="badge badge-green">Meta titles & descriptions</span>
        <span class="badge badge-green">Open Graph & Twitter cards</span>
        <span class="badge badge-yellow">CSRF / XSS hardening</span>
        <span class="badge badge-yellow">Secure sessions & auth</span>
        <span class="badge badge-blue">Image/CSS/JS optimization</span>
        <span class="badge badge-blue">Query / cache review</span>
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
            : 'Claude AI is not currently available. Check CLAUDE_API_KEY and ensure the PHP cURL extension is enabled.' ?>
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
          <td style="color:#5E655C;font-size:11px"><?=date('d M Y H:i',strtotime($p['created_at']))?></td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="active"/><button class="btn btn-green btn-sm">✓ Approve</button></form>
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
          <td style="color:#5E655C;font-size:11px;white-space:nowrap"><?=date('d M H:i',strtotime($e['created_at']))?></td>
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
