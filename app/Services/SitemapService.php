<?php
declare(strict_types=1);
namespace IqpBox\Services;

/** v15.32: every public page with the day it last changed: for /sitemap.xml and for telling Bing (IndexNowService). */
final class SitemapService
{
    /** /world/ is left out: it declares /farm-world as its canonical page. */
    public const PAGES = ['/', '/shop', '/b2b', '/blog', '/farm-world', '/farm', '/features', '/faq', '/prices', '/haulage', '/ai', '/journey', '/export', '/contact', '/terms', '/privacy'];

    /** @return list<array{path:string, at:int}> static pages carry the date of the last build */
    public static function urls(): array
    {
        $root = dirname(__DIR__, 2);
        $built = is_file($root . '/index.html') ? (int)filemtime($root . '/index.html') : time();
        $out = [];
        foreach (self::PAGES as $p) $out[] = ['path' => $p, 'at' => $built];
        $add = function (string $what, string $sql, string $prefix, string $col) use (&$out, $built): void {
            try { foreach (\DB::fetchAll($sql) as $r) $out[] = ['path' => $prefix . rawurlencode((string)$r[$col]), 'at' => strtotime((string)($r['updated_at'] ?? '')) ?: $built]; }
            catch (\Throwable $e) { error_log("sitemap $what: " . $e->getMessage()); }
        };
        // category pages that have something on sale; empty ones are noindex and stay out
        $add('categories', 'SELECT c.slug, MAX(p.updated_at) AS updated_at FROM categories c
            JOIN products p ON p.category_id = c.id AND p.status = "active" WHERE c.active = 1 GROUP BY c.id ORDER BY c.sort_order', '/shop/', 'slug');
        $add('products', 'SELECT slug, updated_at FROM products WHERE status = "active" AND slug <> "" ORDER BY updated_at DESC LIMIT 5000', '/product/', 'slug');
        $add('blog', 'SELECT slug, updated_at FROM blog_posts WHERE status = "published" AND published_at <= NOW() ORDER BY published_at DESC', '/blog/', 'slug');
        $add('rfq', 'SELECT id, updated_at FROM rfqs WHERE status = "open" AND (expires_at IS NULL OR expires_at > NOW()) LIMIT 1000', '/rfq/', 'id');
        return $out;
    }
}
