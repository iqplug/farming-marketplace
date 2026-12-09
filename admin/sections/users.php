<?php
// Admin section: users (included by admin/index.php; shares its variables)
      $roleFilter = preg_replace('/[^a-z]/','', $_GET['role'] ?? '');
      $rWhere = $roleFilter ? "WHERE u.role='$roleFilter'" : '';
      $allUsers = \DB::fetchAll(
          "SELECT u.*,COUNT(DISTINCT p.id) AS products,COUNT(DISTINCT o.id) AS orders,
                  COALESCE(SUM(o.total),0) AS spend
           FROM users u
           LEFT JOIN products p ON p.seller_id=u.id
           LEFT JOIN orders o   ON o.buyer_id=u.id
           $rWhere
           GROUP BY u.id ORDER BY u.created_at DESC LIMIT 200"
      );
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div class="page-title" style="margin:0">👥 Users</div>
      <div style="display:flex;gap:5px;flex-wrap:wrap">
        <?php foreach([''=> 'All','buyer'=>'Buyers','farmer'=>'Farmers','wholesaler'=>'Wholesalers','admin'=>'Admins'] as $v=>$l): ?>
          <a href="?section=users&role=<?=$v?>" class="btn <?=($roleFilter===$v)?'btn-green':'btn-gray'?> btn-sm"><?=$l?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Products</th><th>Orders</th><th>Total Spend</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($allUsers as $u):
          $isMe=$u['id']===(int)auth()['id'];
          $rc=match($u['role']){'admin'=>'badge-purple','farmer','wholesaler'=>'badge-green',default=>'badge-blue'};
        ?>
        <tr>
          <td style="color:#5E655C"><?=$u['id']?></td>
          <td><span style="font-weight:600"><?=h(mb_substr($u['name'],0,18))?></span><?php if($isMe): ?> <span style="color:#12633A;font-size:13px">(You)</span><?php endif; ?></td>
          <td style="color:#5E655C;font-size:12px"><?=h($u['email'])?></td>
          <td><span class="badge <?=$rc?>" style="text-transform:capitalize"><?=h($u['role'])?></span></td>
          <td style="text-align:center"><?=$u['products']?></td>
          <td style="text-align:center"><?=$u['orders']?></td>
          <td>₦<?=number_format($u['spend'],0)?></td>
          <td><span class="badge <?=$u['status']==='active'?'badge-green':'badge-red'?>"><?=ucfirst($u['status'])?></span></td>
          <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M Y',strtotime($u['created_at']))?></td>
          <td>
            <?php if(!$isMe): ?>
            <div style="display:flex;gap:3px;flex-wrap:wrap">
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="user_status"/><input type="hidden" name="uid" value="<?=$u['id']?>"/><input type="hidden" name="status" value="<?=$u['status']==='active'?'suspended':'active'?>"/><button class="btn <?=$u['status']==='active'?'btn-red':'btn-green'?> btn-sm"><?=$u['status']==='active'?'Suspend':'Restore'?></button></form>
              <form method="POST" style="display:flex;gap:3px;align-items:center">
                <?=csrfField()?><input type="hidden" name="act" value="user_role"/><input type="hidden" name="uid" value="<?=$u['id']?>"/>
                <select name="role" aria-label="Role for <?= h($u['name'] ?? (string)$u['id']) ?>" class="form-input" style="margin:0;padding:6px 8px;width:110px;font-size:13px;min-height:36px">
                  <?php foreach((auth()['role'] ?? '') === 'superadmin' ? ['buyer','farmer','wholesaler','admin','superadmin'] : ['buyer','farmer','wholesaler'] as $r): ?><option value="<?=$r?>" <?=$u['role']===$r?'selected':''?>><?=ucfirst($r)?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-blue btn-sm">Set</button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
