<?php
require __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/database.php';

header('Content-Type: application/xml; charset=UTF-8');
echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach (\IqpBox\Services\SitemapService::urls() as $u) {
    echo "  <url>\n    <loc>" . h(rtrim(SITE_URL, '/') . $u['path']) . "</loc>\n    <lastmod>" . h(date('Y-m-d', $u['at'])) . "</lastmod>\n  </url>\n";
}
echo '</urlset>';
