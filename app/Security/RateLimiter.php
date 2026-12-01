<?php

namespace IqpBox\Security;

/**
 * Fixed-window rate limits stored in the database, so they hold whether or not the client keeps cookies.
 * Keys are hashed (emails and IPs are never stored in clear here).
 */
final class RateLimiter
{
    private static function win(int $window, int $now): int { return intdiv($now, $window) * $window; }
    private static function h(string $key): string { return hash('sha256', $key); }

    /** Counts one hit. True = allowed (this hit is within the limit). */
    public static function hit(string $bucket, string $key, int $max, int $windowSeconds, ?int $now = null): bool
    {
        $now ??= time();
        $w = self::win($windowSeconds, $now);
        \DB::run('INSERT INTO rate_limits (bucket,key_hash,window_start,hits) VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE hits=hits+1', [$bucket, self::h($key), $w]);
        return self::count($bucket, $key, $windowSeconds, $now) <= $max;
    }

    /** Hits so far in the current window, without counting a new one. */
    public static function count(string $bucket, string $key, int $windowSeconds, ?int $now = null): int
    {
        $now ??= time();
        $r = \DB::fetch('SELECT hits FROM rate_limits WHERE bucket=? AND key_hash=? AND window_start=?', [$bucket, self::h($key), self::win($windowSeconds, $now)]);
        return (int)($r['hits'] ?? 0);
    }

    public static function retryAfter(string $bucket, string $key, int $windowSeconds, ?int $now = null): int
    {
        $now ??= time();
        return self::win($windowSeconds, $now) + $windowSeconds - $now;
    }

    public static function clear(string $bucket, string $key): void
    {
        \DB::run('DELETE FROM rate_limits WHERE bucket=? AND key_hash=?', [$bucket, self::h($key)]);
    }

    public static function purge(int $olderThanSeconds = 86400): int
    {
        return \DB::run('DELETE FROM rate_limits WHERE window_start < ?', [time() - $olderThanSeconds]);
    }
}
