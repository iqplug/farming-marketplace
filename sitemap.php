<?php
require __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/database.php';

header('Content-Type: application/xml; charset=UTF-8');
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";

$pages = [
    '/',
    '/products.php',
    '/categories.php',
    '/marketplace.php',
    '/blog.php',
    '/contact.php',
    '/ai-agent.php',
    '/world/',
    '/terms.php',
    '/privacy.php',
    '/faq.php',
    '/import-services.php'
];

foreach ($pages as $p) {
    $loc = rtrim(SITE_URL, '/') . $p;
    echo "  <url>\n    <loc>" . h($loc) . "</loc>\n    <changefreq>weekly</changefreq>\n  </url>\n";
}

// include products by slug when available
try {
    $rows = \DB::fetchAll('SELECT id,slug,updated_at FROM products WHERE status = "active" ORDER BY updated_at DESC LIMIT 2000');
    foreach ($rows as $r) {
        if (!empty($r['slug'])) {
            $loc = SITE_URL . '/products.php?slug=' . rawurlencode($r['slug']);
        } else {
            $loc = SITE_URL . '/products.php?id=' . (int)$r['id'];
        }
        $last = $r['updated_at'] ?? null;
        echo "  <url>\n    <loc>" . h($loc) . "</loc>\n";
        if ($last) echo "    <lastmod>" . h(date('Y-m-d', strtotime($last))) . "</lastmod>\n";
        echo "    <changefreq>weekly</changefreq>\n  </url>\n";
    }
} catch (Throwable $e) {
    // ignore DB errors; sitemap will at least contain static pages
}

echo '</urlset>';

