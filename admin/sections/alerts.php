<?php
// Admin section: alerts (included by admin/index.php; shares its variables)
      $alerts = \DB::fetchAll('SELECT pa.*,p.name AS prod_name,p.price AS current_price,u.name AS user_name,u.email AS user_email FROM price_alerts pa JOIN products p ON p.id=pa.product_id JOIN users u ON u.id=pa.user_id ORDER BY pa.created_at DESC LIMIT 100');
    ?>
    <div class="page-title">🔔 Price Alerts</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>User</th><th>Product</th><th>Alert</th><th>Current Price</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($alerts as $a):
          $fire=(float)$a['current_price']<=(float)$a['target_price'];   // alerts fire when the price falls to the target (PriceAlertService)
        ?>
        <tr>
          <td><div style="font-weight:600"><?=h($a['user_name'])?></div><div style="color:#5E655C;font-size:11px"><?=h($a['user_email'])?></div></td>
          <td style="color:#1B1D1A"><?=h($a['prod_name'])?></td>
          <td><span class="badge badge-blue">at or below ₦<?=number_format((float)$a['target_price'],0)?></span></td>
          <td style="color:<?=$fire?'#12633A':'#1B1D1A'?>;font-weight:700">₦<?=number_format($a['current_price'],0)?><?php if($fire): ?> ✅<?php endif; ?></td>
          <td><span class="badge <?=$a['active']?'badge-green':'badge-gray'?>"><?=$a['active']?'Watching':'Sent or removed'?></span></td>
          <td style="color:#5E655C;font-size:11px;white-space:nowrap"><?=date('d M Y',strtotime($a['created_at']))?></td>
          <td><form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="delete_alert"/><input type="hidden" name="aid" value="<?=$a['id']?>"/><button class="btn btn-red btn-sm" onclick="return confirm('Delete?')">🗑</button></form></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
