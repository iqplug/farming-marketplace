<?php
// v13 section 9: does Farm World sell? Paid orders that started in the world vs the 2D shop, and use of each feature.
$wrDays = max(7, min(365, (int)($_GET['days'] ?? 30)));
$wr = dbTableExists('world_events') ? \IqpBox\Services\WorldEventService::results($wrDays) : null;
$wrNames = ['world_enter' => 'Visits (sessions)', 'stall_open' => 'Stalls opened', 'product_view' => 'Products viewed', 'add_to_cart' => 'Added to cart', 'bid' => 'Auction bids', 'pledge' => 'Group-buy pledges', 'quote' => 'Haulage quotes', 'board_tap' => 'Price board taps', 'live_view' => 'Live video views', 'shared_cart' => 'Shared carts', 'farm_visit' => 'Farm visits'];
?>
<div class="page-title">📈 Farm World results</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">An order counts as from Farm World when the buyer added one of its products to the cart inside Farm World in the 7 days before ordering. Phase D (voice, guide, headset) starts only if Farm World brings at least 10% of paid orders over 60 days.
  <a href="/admin/?section=worldresults&days=30">30 days</a> · <a href="/admin/?section=worldresults&days=60">60 days</a> · <a href="/admin/?section=worldresults&days=90">90 days</a></p>
<?php if (!$wr): ?><div class="card">Run php scripts/install_db.php first.</div><?php else: ?>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:16px">
  <table><thead><tr><th>Last <?= (int)$wr['days'] ?> days</th><th>Paid orders</th><th>Naira</th></tr></thead><tbody>
    <tr><td>Started in Farm World</td><td><?= (int)$wr['world']['orders'] ?></td><td>₦<?= h(number_format($wr['world']['naira'], 2)) ?></td></tr>
    <tr><td>Everything else (2D shop, RFQs, auctions on the site)</td><td><?= (int)$wr['site']['orders'] ?></td><td>₦<?= h(number_format($wr['site']['naira'], 2)) ?></td></tr>
    <tr><td><b>Farm World share</b></td><td colspan="2"><b><?= h((string)$wr['world_share']) ?>%</b> · <?= $wr['go_phase_d'] ? '<span class="badge badge-green">Phase D: go</span>' : '<span class="badge badge-gray">Phase D: not yet</span>' ?> (needs 20+ paid orders and 10%+)</td></tr>
  </tbody></table>
</div>
<div class="card" style="padding:0;overflow-x:auto">
  <table><thead><tr><th>In Farm World</th><th>Count</th></tr></thead><tbody>
  <tr><td>Different visitors</td><td><?= (int)$wr['world_visitors'] ?></td></tr>
  <?php foreach ($wrNames as $k => $label): ?><tr><td><?= h($label) ?></td><td><?= (int)($wr['events'][$k] ?? 0) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
