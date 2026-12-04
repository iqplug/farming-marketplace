<?php
namespace IqpBox\Services;

/**
 * IQPScore™ — real trust score 300–850.
 * Weighting: verified orders 40% · ratings 25% · response time 20% · KYC 15%.
 * Every component with no data contributes 0 (never invented).
 * Uses global \DB (PDO wrapper). Framework-agnostic — callable from
 * controllers, actions/process.php, cron/daily.php, or api/score.php.
 */
final class IqpScoreService
{
    public const BASE = 300;
    public const MAX_ORDERS = 220;   // 40%
    public const MAX_RATING = 137;   // 25%
    public const MAX_RESPONSE = 110; // 20%
    public const MAX_KYC = 83;       // 15%

    public static function computeFor(int $userId): array
    {
        $orderPts    = self::orderPoints($userId);
        $ratingPts   = self::ratingPoints($userId);
        $responsePts = self::responsePoints($userId);
        $kycPts      = self::kycPoints($userId);

        $score = self::BASE + $orderPts + $ratingPts + $responsePts + $kycPts;
        $score = max(300, min(850, (int)round($score)));
        $tier  = self::tier($score);

        self::persist($userId, $score, $orderPts, $ratingPts, $responsePts, $kycPts, $tier);

        return [
            'score' => $score,
            'tier'  => $tier,
            'breakdown' => [
                ['label' => 'Verified Orders', 'pts' => $orderPts,    'max' => self::MAX_ORDERS,   'pct' => (int)round($orderPts / self::MAX_ORDERS * 100)],
                ['label' => 'Ratings',         'pts' => $ratingPts,   'max' => self::MAX_RATING,   'pct' => (int)round($ratingPts / self::MAX_RATING * 100)],
                ['label' => 'Response Time',   'pts' => $responsePts, 'max' => self::MAX_RESPONSE, 'pct' => (int)round($responsePts / self::MAX_RESPONSE * 100)],
                ['label' => 'KYC Verification','pts' => $kycPts,      'max' => self::MAX_KYC,      'pct' => (int)round($kycPts / self::MAX_KYC * 100)],
            ],
        ];
    }

    /** Cached read; computes + persists if missing. */
    public static function getFor(int $userId): array
    {
        try {
            if (self::tableExists('iqp_scores')) {
                $row = \DB::fetch('SELECT * FROM iqp_scores WHERE user_id = ?', [$userId]);
                if ($row) {
                    return [
                        'score' => (int)$row['score'],
                        'tier'  => $row['tier'],
                        'breakdown' => [
                            ['label' => 'Verified Orders', 'pts' => (int)$row['verified_orders_pts'], 'max' => self::MAX_ORDERS,   'pct' => (int)round($row['verified_orders_pts'] / self::MAX_ORDERS * 100)],
                            ['label' => 'Ratings',         'pts' => (int)$row['rating_pts'],          'max' => self::MAX_RATING,   'pct' => (int)round($row['rating_pts'] / self::MAX_RATING * 100)],
                            ['label' => 'Response Time',   'pts' => (int)$row['response_pts'],        'max' => self::MAX_RESPONSE, 'pct' => (int)round($row['response_pts'] / self::MAX_RESPONSE * 100)],
                            ['label' => 'KYC Verification','pts' => (int)$row['kyc_pts'],             'max' => self::MAX_KYC,      'pct' => (int)round($row['kyc_pts'] / self::MAX_KYC * 100)],
                        ],
                    ];
                }
            }
        } catch (\Throwable $e) { error_log('IqpScore getFor: ' . $e->getMessage()); }
        return self::computeFor($userId);
    }

    private static function orderPoints(int $userId): int
    {
        try {
            $r = \DB::fetch(
                "SELECT COUNT(*) AS n FROM orders
                 WHERE seller_id = ? AND payment_status = 'paid' AND status = 'delivered'",
                [$userId]
            );
            $n = (int)($r['n'] ?? 0);
            return (int)min(self::MAX_ORDERS, $n * 11);
        } catch (\Throwable $e) { return 0; }
    }

    private static function ratingPoints(int $userId): int
    {
        try {
            $r = \DB::fetch(
                "SELECT AVG(rv.rating) AS avg_r, COUNT(*) AS c
                 FROM reviews rv JOIN products p ON p.id = rv.product_id
                 WHERE p.seller_id = ? AND rv.status = 'visible'",
                [$userId]
            );
            $c = (int)($r['c'] ?? 0);
            if ($c === 0) return 0;
            $avg = (float)$r['avg_r'];
            if ($avg < 1) return 0;
            return (int)round((($avg - 1) / 4) * self::MAX_RATING);
        } catch (\Throwable $e) { return 0; }
    }

    private static function responsePoints(int $userId): int
    {
        try {
            // Median hours from RFQ creation to this seller's quote.
            $rows = \DB::fetchAll(
                "SELECT TIMESTAMPDIFF(HOUR, r.created_at, q.created_at) AS hrs
                 FROM rfq_quotes q JOIN rfqs r ON r.id = q.rfq_id
                 WHERE q.seller_id = ? AND q.created_at >= r.created_at
                 ORDER BY hrs ASC",
                [$userId]
            );
            if (!$rows) return 0;
            $vals = array_map(fn($x) => (int)$x['hrs'], $rows);
            $mid = intdiv(count($vals), 2);
            $median = count($vals) % 2 ? $vals[$mid] : (int)round(($vals[$mid - 1] + $vals[$mid]) / 2);
            if ($median < 2)  return self::MAX_RESPONSE;
            if ($median < 6)  return 85;
            if ($median < 24) return 55;
            if ($median < 72) return 25;
            return 0;
        } catch (\Throwable $e) { return 0; }
    }

    private static function kycPoints(int $userId): int
    {
        try {
            $r = \DB::fetch('SELECT verification_level FROM seller_verification WHERE seller_id = ?', [$userId]);
            return match ($r['verification_level'] ?? '') {
                'premium'  => self::MAX_KYC,
                'verified' => 60,
                'basic'    => 25,
                default    => 0,
            };
        } catch (\Throwable $e) { return 0; }
    }

    private static function tier(int $s): string
    {
        return match (true) {
            $s >= 800 => 'Elite',
            $s >= 700 => 'Trusted',
            $s >= 550 => 'Established',
            $s >= 400 => 'Growing',
            default   => 'New',
        };
    }

    private static function persist(int $userId, int $score, int $o, int $rt, int $rp, int $k, string $tier): void
    {
        try {
            if (!self::tableExists('iqp_scores')) {
                \DB::run("CREATE TABLE IF NOT EXISTS iqp_scores (
                    user_id INT PRIMARY KEY, score INT NOT NULL DEFAULT 300,
                    verified_orders_pts INT DEFAULT 0, rating_pts INT DEFAULT 0,
                    response_pts INT DEFAULT 0, kyc_pts INT DEFAULT 0,
                    tier VARCHAR(20) DEFAULT 'New',
                    computed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
            \DB::run(
                "INSERT INTO iqp_scores (user_id,score,verified_orders_pts,rating_pts,response_pts,kyc_pts,tier)
                 VALUES (?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE score=VALUES(score), verified_orders_pts=VALUES(verified_orders_pts),
                 rating_pts=VALUES(rating_pts), response_pts=VALUES(response_pts), kyc_pts=VALUES(kyc_pts), tier=VALUES(tier)",
                [$userId, $score, $o, $rt, $rp, $k, $tier]
            );
        } catch (\Throwable $e) { error_log('IqpScore persist: ' . $e->getMessage()); }
    }

    private static function tableExists(string $t): bool
    {
        try {
            $r = \DB::fetch("SELECT COUNT(*) n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?", [$t]);
            return (int)($r['n'] ?? 0) > 0;
        } catch (\Throwable $e) { return false; }
    }
}
