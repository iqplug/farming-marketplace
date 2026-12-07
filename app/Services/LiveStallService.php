<?php

namespace IqpBox\Services;

/**
 * Live selling at Farm World stalls (v12 Later phase). A stall owner says they are live now, with a short note, optionally
 * one of their products and a link to a live video on YouTube, Facebook, Instagram or TikTok (we never host video).
 * A session lasts up to 3 hours or until they stop. Farm World shows who is live in that city.
 */
final class LiveStallService
{
    public const MAX_MINUTES = 180;
    public const VIDEO_HOSTS = ['youtube.com', 'youtu.be', 'facebook.com', 'fb.watch', 'instagram.com', 'tiktok.com'];

    public static function start(int $sellerId, string $note, ?int $productId, string $videoUrl, int $minutes): void
    {
        $stall = \DB::fetch('SELECT id FROM world_stalls WHERE seller_id=? ORDER BY id LIMIT 1', [$sellerId]);
        if (!$stall) throw new \DomainException('You need a Farm World stall to go live. Rent one in Farm World first.');
        $note = trim(preg_replace('/\s+/', ' ', $note));
        if (mb_strlen($note) < 5 || mb_strlen($note) > 160) throw new \DomainException('Write a short note (5 to 160 letters) saying what you are showing.');
        if ($productId && !\DB::fetch('SELECT id FROM products WHERE id=? AND seller_id=? AND status="active"', [$productId, $sellerId])) {
            throw new \DomainException('Pick one of your own active products.');
        }
        $videoUrl = trim($videoUrl);
        if ($videoUrl !== '') {
            $host = strtolower((string)parse_url($videoUrl, PHP_URL_HOST));
            $ok = str_starts_with($videoUrl, 'https://') && array_filter(self::VIDEO_HOSTS, fn($h) => $host === $h || str_ends_with($host, '.' . $h));
            if (!$ok || strlen($videoUrl) > 255) throw new \DomainException('The video link must be an https link on YouTube, Facebook, Instagram or TikTok.');
        }
        $minutes = max(10, min(self::MAX_MINUTES, $minutes));
        \DB::run('UPDATE stall_live SET ends_at = NOW() WHERE seller_id=? AND ends_at > NOW()', [$sellerId]);
        \DB::insert('INSERT INTO stall_live (seller_id,stall_id,product_id,note,video_url,started_at,ends_at) VALUES (?,?,?,?,?,NOW(), NOW() + INTERVAL ' . $minutes . ' MINUTE)',
            [$sellerId, (int)$stall['id'], $productId ?: null, $note, $videoUrl ?: null]);
    }

    public static function stop(int $sellerId): void
    {
        \DB::run('UPDATE stall_live SET ends_at = NOW() WHERE seller_id=? AND ends_at > NOW()', [$sellerId]);
    }

    public static function mine(int $sellerId): ?array
    {
        $r = \DB::fetch('SELECT * FROM stall_live WHERE seller_id=? AND ends_at > NOW() ORDER BY id DESC LIMIT 1', [$sellerId]);
        return $r ? ['live' => true, 'note' => $r['note'], 'video_url' => $r['video_url'], 'product_id' => $r['product_id'] ? (int)$r['product_id'] : null, 'ends_at' => $r['ends_at']] : null;
    }

    public static function forCity(int $cityId): array
    {
        return \DB::fetchAll("SELECT l.stall_id, l.note, l.video_url, l.ends_at, s.market_id, s.title AS stall, u.name AS seller, p.name AS product, p.slug
            FROM stall_live l JOIN world_stalls s ON s.id=l.stall_id JOIN world_markets m ON m.id=s.market_id
            JOIN users u ON u.id=l.seller_id AND u.status='active'
            LEFT JOIN products p ON p.id=l.product_id AND p.status='active'
            WHERE m.city_id=? AND l.ends_at > NOW() ORDER BY l.started_at DESC LIMIT 8", [$cityId]);
    }
}
