<?php
require __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/database.php';

header('Content-Type: application/xml; charset=UTF-8');
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

// /world/ is left out: it declares /farm-world as its canonical page. Static pages carry the date of the last build.
$pages = ['/', '/shop', '/b2b', '/blog', '/farm-world', '/farm', '/features', '/faq', '/prices', '/haulage', '/ai', '/journey', '/export', '/contact', '/terms', '/privacy'];
$built = is_file(__DIR__ . '/index.html') ? date('Y-m-d', (int)filemtime(__DIR__ . '/index.html')) : date('Y-m-d');
$url = function (string $loc, ?string $last = null): void {
    echo "  <url>\n    <loc>" . h(rtrim(SITE_URL, '/') . $loc) . "</loc>\n";
    if ($last) echo "    <lastmod>" . h(date('Y-m-d', strtotime($last))) . "</lastmod>\n";
    echo "  </url>\n";
};
foreach ($pages as $p) $url($p, $built);
try {
    // category pages that have something on sale; empty ones are noindex and stay out
    foreach (\DB::fetchAll('SELECT c.slug, MAX(p.updated_at) AS updated_at FROM categories c
            JOIN products p ON p.category_id = c.id AND p.status = "active" WHERE c.active = 1 GROUP BY c.id ORDER BY c.sort_order') as $r) {
        $url('/shop/' . rawurlencode($r['slug']), $r['updated_at'] ?: $built);
    }
} catch (Throwable $e) { error_log('sitemap categories: ' . $e->getMessage()); }
try {
    foreach (\DB::fetchAll('SELECT slug, updated_at FROM products WHERE status = "active" AND slug <> "" ORDER BY updated_at DESC LIMIT 5000') as $r) {
        $url('/product/' . rawurlencode($r['slug']), $r['updated_at'] ?: $built);
    }
} catch (Throwable $e) { error_log('sitemap products: ' . $e->getMessage()); }
try {
    foreach (\DB::fetchAll('SELECT slug, updated_at FROM blog_posts WHERE status = "published" AND published_at <= NOW() ORDER BY published_at DESC') as $r) {
        $url('/blog/' . rawurlencode($r['slug']), $r['updated_at'] ?: $built);
    }
} catch (Throwable $e) { error_log('sitemap blog: ' . $e->getMessage()); }
try {
    foreach (\DB::fetchAll('SELECT id, updated_at FROM rfqs WHERE status = "open" AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1000') as $r) {
        $url('/rfq/' . (int)$r['id'], $r['updated_at'] ?: $built);
    }
} catch (Throwable $e) { error_log('sitemap rfq: ' . $e->getMessage()); }

echo '</urlset>';
