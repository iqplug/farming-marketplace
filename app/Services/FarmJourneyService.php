<?php

namespace IqpBox\Services;

/**
 * v15.3 Seller farm journey. A seller links posts from their own Facebook, Instagram, TikTok, YouTube or X accounts and
 * their profile pages. Only links to those sites are accepted. Buyers see them on /farm/<seller id>: each post shows as a
 * card and is loaded from the platform only when the buyer taps "Show here" (no third-party scripts; iframes only, from
 * hosts allowed in the Content-Security-Policy).
 */
final class FarmJourneyService
{
    public const PLATFORMS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'x' => 'X (Twitter)'];
    private const MAX_POSTS = 60;

    private static function host(string $url): string
    {
        return strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.)/', '', (string)parse_url($url, PHP_URL_HOST)));
    }

    private static function clean(string $url): string
    {
        $url = trim($url);
        if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
        if (!filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 480) throw new \DomainException('Paste the full link to the post (it starts with https://).');
        return preg_replace('#^http://#i', 'https://', $url);
    }

    /** The platform of a link, or null if it is not one we accept. */
    public static function platformOf(string $url): ?string
    {
        $h = self::host($url);
        return match (true) {
            in_array($h, ['facebook.com', 'fb.watch', 'fb.com'], true) => 'facebook',
            $h === 'instagram.com' => 'instagram',
            in_array($h, ['tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'], true) => 'tiktok',
            in_array($h, ['youtube.com', 'youtu.be', 'music.youtube.com'], true) => 'youtube',
            in_array($h, ['x.com', 'twitter.com'], true) => 'x',
            default => null,
        };
    }

    /** [platform, canonical url, embed url or null] for a post link. */
    public static function parse(string $raw): array
    {
        $url = self::clean($raw);
        $p = self::platformOf($url);
        if (!$p) throw new \DomainException('Use a link from Facebook, Instagram, TikTok, YouTube or X.');
        $path = (string)parse_url($url, PHP_URL_PATH);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
        $embed = null;
        if ($p === 'youtube') {
            $id = self::host($url) === 'youtu.be' ? trim($path, '/') : ($q['v'] ?? (preg_match('#/(shorts|embed|live)/([\w-]{6,})#', $path, $m) ? $m[2] : ''));
            if (!preg_match('/^[\w-]{6,20}$/', (string)$id)) throw new \DomainException('That YouTube link does not point to a video.');
            $embed = 'https://www.youtube-nocookie.com/embed/' . $id;
            $url = 'https://www.youtube.com/watch?v=' . $id;
        } elseif ($p === 'instagram') {
            if (!preg_match('#^/(p|reel|reels|tv)/([\w-]{5,})#', $path, $m)) throw new \DomainException('Use the link of one Instagram post or reel (instagram.com/p/… or /reel/…). Add your profile under "Your pages".');
            $kind = $m[1] === 'reels' ? 'reel' : $m[1];
            $url = 'https://www.instagram.com/' . $kind . '/' . $m[2] . '/';
            $embed = $url . 'embed';
        } elseif ($p === 'tiktok') {
            if (preg_match('#/video/(\d{8,25})#', $path, $m)) { $embed = 'https://www.tiktok.com/embed/v2/' . $m[1]; }
            // short links (vm.tiktok.com/…) open on TikTok; they cannot be shown here without fetching them
        } elseif ($p === 'facebook') {
            if (trim($path, '/') === '' || preg_match('#^/(profile\.php)?/?$#', $path)) throw new \DomainException('Use the link of one Facebook post or video. Add your page under "Your pages".');
            $embed = 'https://www.facebook.com/plugins/' . (preg_match('#/(videos|watch|reel)/#', $path) || self::host($url) === 'fb.watch' ? 'video' : 'post') . '.php?href=' . rawurlencode($url) . '&show_text=true&width=500';
        } elseif ($p === 'x') {
            if (!preg_match('#/status/(\d{8,25})#', $path, $m)) throw new \DomainException('Use the link of one post on X (x.com/…/status/…).');
            $embed = 'https://platform.twitter.com/embed/Tweet.html?id=' . $m[1] . '&dnt=true';
        }
        return [$p, $url, $embed];
    }

    private static function requireSeller(int $sellerId): void
    {
        $u = \DB::fetch('SELECT role FROM users WHERE id=? AND status="active"', [$sellerId]);
        if (!$u || !in_array($u['role'], ['farmer', 'wholesaler', 'admin', 'superadmin'], true)) throw new \DomainException('Farm journeys are for sellers.');
    }

    public static function add(int $sellerId, string $url, string $caption = ''): array
    {
        self::requireSeller($sellerId);
        [$p, $url, $embed] = self::parse($url);
        if ((int)\DB::fetch('SELECT COUNT(*) n FROM farm_journey_posts WHERE seller_id=?', [$sellerId])['n'] >= self::MAX_POSTS) throw new \DomainException('You can show up to ' . self::MAX_POSTS . ' posts. Remove an old one first.');
        if (\DB::fetch('SELECT 1 x FROM farm_journey_posts WHERE seller_id=? AND url=?', [$sellerId, $url])) throw new \DomainException('That post is already on your farm journey.');
        $caption = mb_substr(trim(strip_tags($caption)), 0, 280);
        \DB::insert('INSERT INTO farm_journey_posts (seller_id, platform, url, embed, caption) VALUES (?,?,?,?,?)', [$sellerId, $p, $url, $embed, $caption]);
        return self::view($sellerId);
    }

    public static function remove(int $sellerId, int $postId): array
    {
        \DB::run('DELETE FROM farm_journey_posts WHERE id=? AND seller_id=?', [$postId, $sellerId]);
        return self::view($sellerId);
    }

    /** Profile links: platform => url (blank removes). */
    public static function setLinks(int $sellerId, array $in): array
    {
        self::requireSeller($sellerId);
        foreach (array_keys(self::PLATFORMS) as $p) {
            if (!array_key_exists($p, $in)) continue;
            $v = trim((string)$in[$p]);
            if ($v === '') { \DB::run('DELETE FROM farm_social_links WHERE seller_id=? AND platform=?', [$sellerId, $p]); continue; }
            if (preg_match('/^@?[\w.]{2,40}$/', $v)) {   // a handle
                $v = ['facebook' => 'https://www.facebook.com/', 'instagram' => 'https://www.instagram.com/', 'tiktok' => 'https://www.tiktok.com/@', 'youtube' => 'https://www.youtube.com/@', 'x' => 'https://x.com/'][$p] . ltrim($v, '@');
            }
            $v = self::clean($v);
            if (self::platformOf($v) !== $p) throw new \DomainException('The ' . self::PLATFORMS[$p] . ' link must be on ' . self::PLATFORMS[$p] . '.');
            \DB::run('REPLACE INTO farm_social_links (seller_id, platform, url) VALUES (?,?,?)', [$sellerId, $p, mb_substr($v, 0, 300)]);
        }
        return self::view($sellerId);
    }

    /** Public view: the seller, their farm (if filled in), profile links and posts (newest first). Null if not a seller. */
    public static function view(int $sellerId): ?array
    {
        if (!dbTableExists('farm_journey_posts')) return null;
        $u = \DB::fetch('SELECT id, name, role, avatar FROM users WHERE id=? AND status="active"', [$sellerId]);
        if (!$u || !in_array($u['role'], ['farmer', 'wholesaler', 'admin', 'superadmin'], true)) return null;
        $links = [];
        foreach (\DB::fetchAll('SELECT platform, url FROM farm_social_links WHERE seller_id=?', [$sellerId]) as $r) $links[$r['platform']] = $r['url'];
        return ['seller_id' => (int)$u['id'], 'name' => $u['name'], 'farm' => FarmProfileService::view($sellerId), 'links' => $links,
            'posts' => array_map(fn($r) => ['id' => (int)$r['id'], 'platform' => $r['platform'], 'label' => self::PLATFORMS[$r['platform']] ?? $r['platform'], 'url' => $r['url'],
                'embed' => $r['embed'], 'caption' => $r['caption'], 'added' => $r['created_at']], \DB::fetchAll('SELECT * FROM farm_journey_posts WHERE seller_id=? ORDER BY id DESC', [$sellerId])),
            'products' => (int)\DB::fetch('SELECT COUNT(*) n FROM products WHERE seller_id=? AND status="active"', [$sellerId])['n']];
    }

    /** Sellers with a farm journey, most recently updated first (for /farm). */
    public static function listing(int $limit = 60): array
    {
        if (!dbTableExists('farm_journey_posts')) return [];
        $rows = \DB::fetchAll('SELECT u.id, u.name, MAX(p.id) last_id, COUNT(p.id) posts FROM farm_journey_posts p JOIN users u ON u.id=p.seller_id AND u.status="active"
                               GROUP BY u.id, u.name ORDER BY last_id DESC LIMIT ' . max(1, min(200, $limit)));
        return array_map(function ($r) {
            $f = \DB::fetch('SELECT state, lga, crops FROM farm_profiles WHERE seller_id=?', [(int)$r['id']]);
            $last = \DB::fetch('SELECT platform, caption FROM farm_journey_posts WHERE id=?', [(int)$r['last_id']]);
            return ['seller_id' => (int)$r['id'], 'name' => $r['name'], 'posts' => (int)$r['posts'], 'where' => $f ? trim($f['lga'] . ', ' . $f['state'], ', ') : '',
                'crops' => $f['crops'] ?? '', 'latest' => ['label' => self::PLATFORMS[$last['platform']] ?? '', 'caption' => $last['caption'] ?? '']];
        }, $rows);
    }

    public static function count(int $sellerId): int
    {
        return dbTableExists('farm_journey_posts') ? (int)\DB::fetch('SELECT COUNT(*) n FROM farm_journey_posts WHERE seller_id=?', [$sellerId])['n'] + (int)\DB::fetch('SELECT COUNT(*) n FROM farm_social_links WHERE seller_id=?', [$sellerId])['n'] : 0;
    }
}
