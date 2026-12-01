<?php
// Makes WebP copies (400/800/1200 px) of every product photo that does not have them yet.
// Run once after upgrading, from the site folder:  php scripts/images/convert_products.php   (add --force to redo all)
// New photos uploaded in Admin get their copies at upload time.
if (php_sapi_name() !== 'cli') { exit; }
require dirname(__DIR__, 2) . '/config/helpers.php';
$force = in_array('--force', $argv, true);
$root = dirname(__DIR__, 2);
$rows = \DB::fetchAll('SELECT id, image_path FROM products WHERE image_path IS NOT NULL AND image_path <> "" AND image_path NOT LIKE "http%"');
$made = $skipped = $missing = 0;
foreach ($rows as $r) {
    $rel = ltrim((string)$r['image_path'], '/');
    if (str_contains($rel, '..')) continue;
    $file = $root . '/' . $rel;
    if (!is_file($file)) { $missing++; echo "missing  #{$r['id']} {$rel}\n"; continue; }
    if (!$force && productImageSrcset($rel) !== null) { $skipped++; continue; }
    $out = \IqpBox\Services\ImageVariants::make($file);
    if ($out) { $made++; echo 'ok       #' . $r['id'] . ' ' . $rel . ' → ' . implode(', ', array_keys($out)) . " px\n"; }
    else echo "skipped  #{$r['id']} {$rel} (not a JPG/PNG/WebP/GIF GD can read)\n";
}
echo "\nDone: {$made} converted, {$skipped} already had WebP copies, {$missing} files missing.\n";
