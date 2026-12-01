<?php
// Image readiness report. Writes database/image_checklist.csv (slug, name, expected filename, status).
//   php scripts/check_images.php
// Drop photos into assets/products/<slug>.jpg (or .jpeg/.png/.webp), then re-run scripts/seed_catalog.php.
// Checks file exists, is a real image, >= 800px on the short side, <= 1.5 MB; and reminds you that YOU must own the rights.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
$root = dirname(__DIR__);
$cat = json_decode((string)file_get_contents($root . '/database/catalog.json'), true);
$out = fopen($root . '/database/image_checklist.csv', 'w'); fputcsv($out, ['slug','name','category','expected_file','status']);
$ok = $missing = $warn = 0;
foreach ($cat['products'] as $p) {
    $f = null; foreach (['jpg','jpeg','png','webp'] as $e) if (is_file("$root/assets/products/{$p['slug']}.$e")) { $f = "assets/products/{$p['slug']}.$e"; break; }
    if (!$f) { $st = 'MISSING'; $missing++; }
    else {
        $i = @getimagesize("$root/$f"); $kb = filesize("$root/$f") / 1024; $issues = [];
        if (!$i) $issues[] = 'not a valid image';
        else { if (min($i[0], $i[1]) < 800) $issues[] = "low-res {$i[0]}x{$i[1]}"; }
        if ($kb > 1536) $issues[] = sprintf('large %.0fKB', $kb);
        if (!empty($p['image_flag']) && stripos($p['image_flag'], 'BLOCKER') !== false) $issues[] = $p['image_flag'];
        if ($issues) { $st = 'WARN: ' . implode('; ', $issues); $warn++; } else { $st = 'OK'; $ok++; }
    }
    fputcsv($out, [$p['slug'], $p['name'], $p['category'], $f ?: "assets/products/{$p['slug']}.jpg", $st]);
}
fclose($out);
printf("%d products: %d OK, %d warnings, %d missing. Checklist: database/image_checklist.csv\n", count($cat['products']), $ok, $warn, $missing);
echo "Reminder: only use photos you took or have a written licence for; reject any with a watermark.\n";
