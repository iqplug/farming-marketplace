<?php
// Real page addresses (/shop, /product/<slug>, /blog/<slug> ...). See app/Http/PageRenderer.php.
require __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/config/database.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$renderer = new \IqpBox\Http\PageRenderer(SITE_URL);
$page = $renderer->resolve($path, array_map('strval', array_filter($_GET, 'is_scalar')));

if ($page['status'] === 301) {
    header('Location: ' . $page['location'], true, 301);
    exit;
}
$shell = @file_get_contents(__DIR__ . '/index.html');
if ($shell === false) {
    http_response_code(500);
    exit('The site is not built. Run: cd tools/build && node build.mjs');
}
http_response_code($page['status']);
header('Content-Type: text/html; charset=UTF-8');
// private: a CDN (Cloudflare "Cache Everything") must not keep a copy of the HTML; browsers check back on every visit,
// so a new deploy shows at once. Assets are cached for a year by their hashed names instead.
header('Cache-Control: private, no-cache, must-revalidate');
echo $renderer->render($page, $shell);
