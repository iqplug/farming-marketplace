<?php
// Admin section: market (included by admin/index.php; shares its variables)
      $allPrices = \DB::fetchAll('SELECT m1.* FROM market_prices m1 INNER JOIN (SELECT crop,MAX(id) AS mid FROM market_prices GROUP BY crop) m2 ON m1.crop=m2.crop AND m1.id=m2.mid ORDER BY m1.crop');
    ?>
    <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start">
      <div>
        <div class="page-title">📈 Market Prices</div>
        <div class="card" style="overflow-x:auto">
          <table>
            <thead><tr><th>Crop</th><th>Price (₦/kg)</th><th>Change</th><th>Trend</th><th>Volume</th><th>Updated</th></tr></thead>
            <tbody>
            <?php foreach($allPrices as $m): $up=$m['trend']==='up'; ?>
            <tr>
              <td style="font-weight:700;color:#1B1D1A"><?=h($m['crop'])?></td>
              <td style="font-weight:700;color:#12633A">₦<?=number_format($m['price'],2)?></td>
              <td><span class="<?=$up?'up':'down'?>" style="font-weight:700"><?=$up?'▲':'▼'?> ₦<?=number_format(abs($m['change_amt']),2)?></span></td>
              <td><span class="badge <?=$up?'badge-green':($m['trend']==='down'?'badge-red':'badge-gray')?>"><?=ucfirst($m['trend'])?></span></td>
              <td style="color:#5E655C"><?=h($m['volume']??'')?></td>
              <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M Y H:i',strtotime($m['recorded_at']))?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card" style="padding:22px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px">Update Price</h3>
        <form method="POST">
          <?=csrfField()?><input type="hidden" name="act" value="update_market"/>
          <label class="form-label">Crop *</label>
          <input aria-label="Crop" class="form-input" name="crop" list="crop-list" placeholder="e.g. Cassava" required/>
          <datalist id="crop-list"><?php foreach($allPrices as $m): ?><option value="<?=h($m['crop'])?>"><?php endforeach; ?></datalist>
          <label class="form-label">Price (₦/kg) *</label><input aria-label="Price (₦/kg)" class="form-input" type="number" name="price" step="0.01" min="0" required/>
          <label class="form-label">Change Amount (₦)</label><input aria-label="Change Amount (₦)" class="form-input" type="number" name="change_amt" step="0.01" value="0"/>
          <label class="form-label">Trend</label>
          <select aria-label="Trend" class="form-input" name="trend"><option value="up">▲ Up</option><option value="down">▼ Down</option><option value="stable">— Stable</option></select>
          <label class="form-label">Volume (optional)</label><input aria-label="Volume (optional)" class="form-input" name="volume" placeholder="e.g. 40 MT"/>
          <label class="form-label">Source *</label><input aria-label="Source" class="form-input" name="source" required placeholder="e.g. Bodija market, 1 Dec visit"/>
          <button class="btn btn-green" style="width:100%;padding:12px">Update →</button>
        </form>
      </div>
    </div>

    <?php
