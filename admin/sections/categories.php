<?php
// Admin section: categories (included by admin/index.php; shares its variables)
      $cats = \DB::fetchAll('SELECT c.*,(SELECT COUNT(*) FROM products WHERE category_id=c.id AND status="active") AS prod_count FROM categories c ORDER BY sort_order');
    ?>
    <div style="display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start">
      <div>
        <div class="page-title">🏷️ Categories</div>
        <div class="card" style="overflow:hidden">
          <table>
            <thead><tr><th>Icon</th><th>Name</th><th>Slug</th><th>Products</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach($cats as $c): ?>
            <tr>
              <td style="font-size:22px"><?=h($c['icon'])?></td>
              <td style="font-weight:600;color:#1B1D1A"><?=h($c['name'])?></td>
              <td style="color:#5E655C;font-size:12px"><?=h($c['slug'])?></td>
              <td style="text-align:center;color:#12633A;font-weight:700"><?=$c['prod_count']?></td>
              <td><span class="badge <?=$c['active']?'badge-green':'badge-gray'?>"><?=$c['active']?'Active':'Hidden'?></span></td>
              <td>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="toggle_category"/><input type="hidden" name="cid" value="<?=$c['id']?>"/><button class="btn <?=$c['active']?'btn-yellow':'btn-green'?> btn-sm"><?=$c['active']?'Hide':'Show'?></button></form>
              </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card" style="padding:22px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px">+ Add Category</h3>
        <form method="POST">
          <?=csrfField()?><input type="hidden" name="act" value="add_category"/>
          <label class="form-label">Name *</label><input aria-label="Name" class="form-input" name="cat_name" placeholder="e.g. Groundnuts" required/>
          <label class="form-label">Icon (emoji)</label><input aria-label="Icon (emoji)" class="form-input" name="cat_icon" placeholder="🥜" maxlength="4"/>
          <label class="form-label">Color</label><input aria-label="Color" class="form-input" type="color" name="cat_color" value="#12633A" style="height:40px;padding:4px"/>
          <button class="btn btn-green" style="width:100%;padding:12px">Add Category</button>
        </form>
      </div>
    </div>

    <?php
