<?php
// Admin section: market (included by admin/index.php; shares its variables)
      $allPrices = \DB::fetchAll('SELECT m1.* FROM market_prices m1 INNER JOIN (SELECT crop,MAX(id) AS mid FROM market_prices GROUP BY crop) m2 ON m1.crop=m2.crop AND m1.id=m2.mid ORDER BY m1.crop');
    ?>
    <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start">
      <div>
        <div class="page-title">📈 Market Prices</div>
        <?php
          // v15.26: prices fill in by themselves from the World Bank (national average of 73 markets) and WFP;
          // a price that looks wrong waits here. Prices typed below always win for 14 days.
          $feed = \IqpBox\Services\MarketPriceFeed::lastRun();
          $held = dbTableExists('market_price_held') ? \DB::fetchAll("SELECT * FROM market_price_held WHERE status='held' ORDER BY created_at DESC LIMIT 50") : [];
        ?>
        <div class="card" style="margin-bottom:16px">
          <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap">
            <div>
              <h3 style="margin:0 0 4px;color:#1B1D1A">Automatic prices</h3>
              <p style="margin:0;color:#5E655C;font-size:14px;max-width:560px">Checked every day from the World Bank's Real-Time Food Prices (national average of 73 Nigerian markets) and WFP (North-East markets, for crops the World Bank doesn't cover). A price publishes by itself unless it moved more than 30% or sits far from IQP listings; then it waits below for you.</p>
              <p style="margin:8px 0 0;font-size:13px;color:#5E655C">
                <?php if ($feed): ?>Last check <?= h(date('d M Y H:i', strtotime((string)$feed['at']))) ?>: <?= (int)($feed['published'] ?? 0) ?> published, <?= (int)($feed['held'] ?? 0) ?> held, <?= (int)($feed['unchanged'] ?? 0) ?> unchanged<?php if (!empty($feed['kept_manual'])): ?>, <?= (int)$feed['kept_manual'] ?> kept as staff entered them<?php endif; ?>.
                  <?php if (!empty($feed['errors'])): ?><br><span style="color:#C8341C">Not reached: <?= h(implode('; ', $feed['errors'])) ?></span><?php endif; ?>
                <?php else: ?>Not checked yet.<?php endif; ?>
              </p>
            </div>
            <form method="POST"><?= csrfField() ?><input type="hidden" name="act" value="market_feed_run"/><button class="btn btn-green">Check prices now</button></form>
          </div>
          <?php if ($held): ?>
          <h4 style="margin:18px 0 8px;color:#1B1D1A">Waiting for you (<?= count($held) ?>)</h4>
          <div style="overflow-x:auto"><table>
            <thead><tr><th>Crop</th><th>New price</th><th>Showing now</th><th>Why it waits</th><th>Source</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($held as $hp): ?>
              <tr>
                <td style="font-weight:700;color:#1B1D1A"><?= h($hp['crop']) ?></td>
                <td style="font-weight:700">₦<?= number_format((float)$hp['price'], 2) ?></td>
                <td><?= $hp['prev_price'] !== null ? '₦' . number_format((float)$hp['prev_price'], 2) : '—' ?></td>
                <td style="color:#7A5A00"><?= h($hp['reason']) ?></td>
                <td style="color:#5E655C;font-size:13px"><?= h($hp['source']) ?></td>
                <td style="white-space:nowrap">
                  <form method="POST" style="display:inline"><?= csrfField() ?><input type="hidden" name="act" value="market_feed_decide"/><input type="hidden" name="id" value="<?= (int)$hp['id'] ?>"/><input type="hidden" name="decision" value="approve"/><button class="btn btn-green btn-sm">Use it</button></form>
                  <form method="POST" style="display:inline"><?= csrfField() ?><input type="hidden" name="act" value="market_feed_decide"/><input type="hidden" name="id" value="<?= (int)$hp['id'] ?>"/><input type="hidden" name="decision" value="reject"/><button class="btn btn-sm">Don't use</button></form>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
          <?php endif; ?>
        </div>
        <div class="card" style="overflow-x:auto">
          <table>
            <thead><tr><th>Crop</th><th>Price (₦/kg)</th><th>Change</th><th>Trend</th><th>Source</th><th>Updated</th></tr></thead>
            <tbody>
            <?php foreach($allPrices as $m): $up=$m['trend']==='up'; ?>
            <tr>
              <td style="font-weight:700;color:#1B1D1A"><?=h($m['crop'])?></td>
              <td style="font-weight:700;color:#12633A">₦<?=number_format($m['price'],2)?></td>
              <td><?php if ((float)$m['change_amt'] == 0): ?><span style="color:#5E655C">—</span><?php else: ?><span class="<?=$up?'up':'down'?>" style="font-weight:700"><?=$up?'▲':'▼'?> ₦<?=number_format(abs($m['change_amt']),2)?></span><?php endif; ?></td>
              <td><span class="badge <?=$up?'badge-green':($m['trend']==='down'?'badge-red':'badge-gray')?>"><?=ucfirst($m['trend'])?></span></td>
              <td style="color:#5E655C;font-size:13px"><?=h($m['source'] ?: ($m['volume'] ?? ''))?></td>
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
