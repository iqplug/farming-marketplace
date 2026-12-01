<?php
// Admin section: reports (included by admin/index.php; shares its variables)
      // Top products by views (30 days)
      $topByViews = \DB::fetchAll('SELECT p.name,p.price,p.unit,COUNT(pv.id) AS views FROM product_views pv JOIN products p ON p.id=pv.product_id WHERE pv.viewed_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) AND p.status="active" GROUP BY p.id ORDER BY views DESC LIMIT 10');
      // Top products by revenue
      $topByRev = \DB::fetchAll('SELECT p.name,SUM(oi.subtotal) AS revenue,SUM(oi.qty) AS sold FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN orders o ON o.id=oi.order_id WHERE o.status NOT IN ("cancelled","refunded") GROUP BY p.id ORDER BY revenue DESC LIMIT 10');
      // Orders by day (last 14 days)
      $ordersByDay = \DB::fetchAll("SELECT DATE(created_at) AS day, COUNT(*) AS cnt, SUM(total) AS rev FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) GROUP BY DATE(created_at) ORDER BY day DESC");
      // Top categories by revenue
      $topCats = \DB::fetchAll('SELECT c.name,c.icon,SUM(oi.subtotal) AS revenue FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN categories c ON c.id=p.category_id JOIN orders o ON o.id=oi.order_id WHERE o.status NOT IN ("cancelled","refunded") GROUP BY c.id ORDER BY revenue DESC LIMIT 8');
      $maxRev = max(array_column($topCats,'revenue')?:[1]);
      $maxViews = max(array_column($topByViews,'views')?:[1]);
    ?>
    <div class="page-title">📑 Reports</div>
    <div class="stat-grid" style="margin-bottom:24px">
      <?php
      $conv = \DB::fetch('SELECT ROUND(COUNT(DISTINCT o.buyer_id)/NULLIF(COUNT(DISTINCT pv.ip)*1.0,0)*100,1) AS rate FROM orders o, product_views pv WHERE o.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)')['rate']??0;
      $avgOrder = \DB::fetch('SELECT ROUND(AVG(total),0) AS avg FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) AND status NOT IN ("cancelled","refunded")')['avg']??0;
      $newUsers = \DB::fetch('SELECT COUNT(*) AS n FROM users WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)')['n']??0;
      foreach([['Views (30d)',number_format(array_sum(array_column($topByViews,'views'))),'👁','#1F5FA8'],['Avg Order Value','₦'.number_format($avgOrder,0),'💰','#12633A'],['New Users (30d)',$newUsers,'👥','#5B2C91'],['Conv. Rate',$conv.'%','📈','#7A5A00']] as [$l,$v,$i,$c]):
      ?>
      <div class="stat-card"><div style="font-size:26px;margin-bottom:6px"><?=$i?></div><div class="stat-val" style="color:<?=$c?>"><?=$v?></div><div class="stat-lbl"><?=$l?></div></div>
      <?php endforeach; ?>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">
      <!-- Top products by views -->
      <div class="card" style="padding:20px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">🔥 Top Products by Views (30d)</h3>
        <div class="bar-wrap">
          <?php foreach($topByViews as $p): $pct=round($p['views']/$maxViews*100); ?>
          <div class="bar-row">
            <div class="bar-label" title="<?=h($p['name'])?>"><?=h(mb_substr($p['name'],0,14))?></div>
            <div class="bar-track"><div class="bar-fill" style="width:<?=$pct?>%"><span class="bar-val"><?=$p['views']?></span></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Top categories by revenue -->
      <div class="card" style="padding:20px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">💰 Revenue by Category</h3>
        <div class="bar-wrap">
          <?php foreach($topCats as $c): $pct=round($c['revenue']/$maxRev*100); ?>
          <div class="bar-row">
            <div class="bar-label"><?=h($c['icon'])?> <?=h(mb_substr($c['name'],0,10))?></div>
            <div class="bar-track"><div class="bar-fill" style="width:<?=$pct?>%;background:linear-gradient(90deg,#7A5A00,#7A5A00)"><span class="bar-val">₦<?=number_format($c['revenue'],0)?></span></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Orders by day table -->
    <div class="card" style="overflow:hidden">
      <div style="padding:14px 18px;border-bottom:1px solid #E2E6DF"><span style="font-weight:700;color:#1B1D1A">📅 Orders Last 14 Days</span></div>
      <table>
        <thead><tr><th>Date</th><th>Orders</th><th>Revenue</th></tr></thead>
        <tbody>
        <?php foreach($ordersByDay as $d): ?>
        <tr>
          <td style="color:#0D4D2C"><?=date('D, d M Y',strtotime($d['day']))?></td>
          <td style="font-weight:700;color:#12633A"><?=$d['cnt']?></td>
          <td style="font-weight:700">₦<?=number_format($d['rev'],0)?></td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($ordersByDay)): ?><tr><td colspan="3" style="color:#5E655C;text-align:center;padding:20px">No orders in the last 14 days</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Top by revenue -->
    <div class="card" style="overflow:hidden;margin-top:20px">
      <div style="padding:14px 18px;border-bottom:1px solid #E2E6DF"><span style="font-weight:700;color:#1B1D1A">🏆 Top Products by Revenue (All Time)</span></div>
      <table>
        <thead><tr><th>Product</th><th>Units Sold</th><th>Revenue</th></tr></thead>
        <tbody>
        <?php foreach($topByRev as $p): ?>
        <tr>
          <td style="font-weight:600;color:#1B1D1A"><?=h($p['name'])?></td>
          <td style="color:#0D4D2C"><?=number_format($p['sold'])?></td>
          <td style="font-weight:700;color:#12633A">₦<?=number_format($p['revenue'],0)?></td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($topByRev)): ?><tr><td colspan="3" style="color:#5E655C;text-align:center;padding:20px">No sales data yet</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php
