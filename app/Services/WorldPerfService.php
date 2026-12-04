<?php

namespace IqpBox\Services;

use IqpBox\Security\ClientIp;
use IqpBox\Security\RateLimiter;

/**
 * Farm World frame rates measured on visitors' real devices (v12). The browser sends one report per visit after
 * about 45 seconds of running: device kind, OS, browser, GPU name, cores, memory, quality level and the measured
 * median and 5th-percentile frames per second. Nothing personal is kept: no account, no IP address, no exact model.
 */
final class WorldPerfService
{
    private const DEVICES = ['phone', 'tablet', 'desktop'];
    private const OSES = ['android', 'ios', 'windows', 'mac', 'linux', 'other'];
    private const BROWSERS = ['chrome', 'safari', 'firefox', 'samsung', 'edge', 'other'];
    private const QUALITY = ['low', 'medium', 'high'];

    public static function record(array $in): void
    {
        $pick = fn(string $k, array $ok) => in_array($v = strtolower((string)($in[$k] ?? '')), $ok, true) ? $v : null;
        $device = $pick('device', self::DEVICES); $os = $pick('os', self::OSES); $br = $pick('browser', self::BROWSERS); $q = $pick('quality', self::QUALITY);
        $med = (float)($in['fps_median'] ?? -1); $low = (float)($in['fps_low'] ?? -1); $sec = (int)($in['seconds'] ?? 0);
        if (!$device || !$os || !$br || !$q || $med <= 0 || $med > 240 || $low <= 0 || $low > $med + 0.05 || $sec < 10 || $sec > 300) {
            throw new \InvalidArgumentException('Bad report.');
        }
        if (!RateLimiter::hit('world_perf', ClientIp::get(), 3, 3600)) return;   // quietly ignore extra reports
        $gpu = mb_substr(preg_replace('/[^\p{L}\p{N} ()\/.,+_-]/u', '', (string)($in['gpu'] ?? '')) ?? '', 0, 80);
        $cores = (int)($in['cores'] ?? 0); $mem = (float)($in['memory_gb'] ?? 0);
        \DB::insert('INSERT INTO world_perf (device, os, browser, gpu, cores, memory_gb, quality, fps_median, fps_low, seconds) VALUES (?,?,?,?,?,?,?,?,?,?)', [
            $device, $os, $br, $gpu, $cores >= 1 && $cores <= 128 ? $cores : null, $mem > 0 && $mem <= 64 ? round($mem, 1) : null,
            $q, round($med, 1), round($low, 1), $sec,
        ]);
    }

    /** Last 30 days, grouped by device, OS and quality: how many visits and how smooth. */
    public static function summary(): array
    {
        return \DB::fetchAll(
            "SELECT device, os, quality, COUNT(*) n, ROUND(AVG(fps_median),1) fps, ROUND(MIN(fps_low),1) worst,
                    SUM(fps_median >= 30) smooth, SUM(fps_median < 20) choppy
             FROM world_perf WHERE created_at >= NOW() - INTERVAL 30 DAY
             GROUP BY device, os, quality ORDER BY n DESC LIMIT 50"
        );
    }

    public static function recent(int $limit = 40): array
    {
        return \DB::fetchAll('SELECT device, os, browser, gpu, cores, memory_gb, quality, fps_median, fps_low, seconds, created_at
                              FROM world_perf ORDER BY id DESC LIMIT ' . max(1, min(200, $limit)));
    }
}
