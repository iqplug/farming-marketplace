<?php
// Apply researched Nigerian market prices to the shop (v12). Safe to re-run: unchanged prices are skipped.
//   php scripts/apply_prices.php [file] [--dry-run] [--activate] [--markup=10]
//     file        default: the newest database/prices/*.json
//     --dry-run   show what would change, change nothing
//     --activate  pending products that have a photo and a SOURCED price go live; estimates always stay pending
//     --markup=N  add N percent to the shop price (the price record keeps the market price)
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/helpers.php';
$args = array_slice($argv, 1); $opt = ['dry_run' => false, 'activate' => false, 'markup' => 0]; $file = null;
foreach ($args as $a) {
    if ($a === '--dry-run') $opt['dry_run'] = true;
    elseif ($a === '--activate') $opt['activate'] = true;
    elseif (preg_match('/^--markup=(\d+(?:\.\d+)?)$/', $a, $m)) $opt['markup'] = (float)$m[1];
    elseif ($a !== '' && $a[0] !== '-') $file = $a;
    else { fwrite(STDERR, "Unknown option: $a\n"); exit(1); }
}
if ($file === null) { $all = glob(dirname(__DIR__) . '/database/prices/*.json') ?: []; sort($all); $file = end($all) ?: ''; }
if (!is_file($file)) { fwrite(STDERR, "Price file not found.\n"); exit(1); }
$data = json_decode((string)file_get_contents($file), true);
if (!is_array($data)) { fwrite(STDERR, 'Price file is not valid JSON: ' . json_last_error_msg() . "\n"); exit(1); }
try { $r = \IqpBox\Services\PriceRecordService::apply($data, $opt); }
catch (\InvalidArgumentException $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
printf("%-34s %12s %12s  %-9s %s\n", 'product', 'old ₦', 'new ₦', 'source', '');
foreach ($r['rows'] as $row) {
    if (abs($row['old'] - $row['new']) < 0.005 && !$row['go_live']) continue;
    printf("%-34s %12s %12s  %-9s %s\n", $row['slug'], number_format($row['old']), number_format($row['new']), $row['confidence'], $row['go_live'] ? 'goes live' : '');
}
echo "\n" . ($opt['dry_run'] ? 'DRY RUN, nothing saved. ' : '') . "{$r['changed']} changed, {$r['unchanged']} already up to date, {$r['activated']} put live.\n";
if ($r['skipped']) echo 'Left alone (rejected or switched off): ' . implode(', ', $r['skipped']) . "\n";
if ($r['not_found']) echo 'Not in this shop: ' . implode(', ', $r['not_found']) . "\n";
$est = count(array_filter($r['rows'], fn($x) => $x['confidence'] === 'estimate'));
if ($est) echo "$est prices are estimates: check them in Admin → Market prices before putting those products live.\n";
