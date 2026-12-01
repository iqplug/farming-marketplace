<?php
require __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/database.php';

header('Content-Type: application/xml; charset=UTF-8');
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

$pages = ['/', '/shop', '/b2b', '/blog', '/farm-world', '/world/', '/ai', '/journey', '/export', '/contact', '/terms', '/privacy', '/faq.php'];
$url = function (string $loc, ?string $last = null): void {
    echo "  <url>\n    <loc>" . h(rtrim(SITE_URL, '/') . $loc) . "</loc>\n";
    if ($last) echo "    <lastmod>" . h(date('Y-m-d', strtotime($last))) . "</lastmod>\n";
    echo "  </url>\n";
};
foreach ($pages as $p) $url($p);
try {
    foreach (\DB::fetchAll('SELECT slug, updated_at FROM products WHERE status = "active" AND slug <> "" ORDER BY updated_at DESC LIMIT 5000') as $r) {
        $url('/product/' . rawurlencode($r['slug']), $r['updated_at'] ?? null);
    }
} catch (Throwable $e) { error_log('sitemap products: ' . $e->getMessage()); }
try {
    foreach (\DB::fetchAll('SELECT slug, updated_at FROM blog_posts WHERE status = "published" AND published_at <= NOW() ORDER BY published_at DESC') as $r) {
        $url('/blog/' . rawurlencode($r['slug']), $r['updated_at'] ?? null);
    }
} catch (Throwable $e) { error_log('sitemap blog: ' . $e->getMessage()); }
try {
    foreach (\DB::fetchAll('SELECT id, updated_at FROM rfqs WHERE status = "open" AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1000') as $r) {
        $url('/rfq/' . (int)$r['id'], $r['updated_at'] ?? null);
    }
} catch (Throwable $e) { error_log('sitemap rfq: ' . $e->getMessage()); }

echo '</urlset>';
