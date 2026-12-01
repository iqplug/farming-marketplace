<?php

namespace IqpBox\Security;

/**
 * Sign-in limits, stored in the database: 5 failed attempts per email and 20 per IP address in 15 minutes.
 * Used by the customer login and the admin login.
 */
final class LoginThrottle
{
    public const WINDOW = 900;
    public const MAX_PER_EMAIL = 5;
    public const MAX_PER_IP = 20;

    private static function emailKey(string $email): string { return strtolower(trim($email)); }

    public static function attempt(string $scope, int $max = 10, int $window = 300): bool
    {
        return RateLimiter::hit('attempt_' . $scope, ClientIp::get(), $max, $window);
    }

    public static function recordFailure(string $email): void
    {
        RateLimiter::hit('login_fail_email', self::emailKey($email), PHP_INT_MAX, self::WINDOW);
        RateLimiter::hit('login_fail_ip', ClientIp::get(), PHP_INT_MAX, self::WINDOW);
    }

    public static function isLocked(string $email, int $maxFailures = self::MAX_PER_EMAIL, int $lockMinutes = 15): bool
    {
        return RateLimiter::count('login_fail_email', self::emailKey($email), $lockMinutes * 60) >= $maxFailures
            || RateLimiter::count('login_fail_ip', ClientIp::get(), self::WINDOW) >= self::MAX_PER_IP;
    }

    /** Minutes until the lock ends (at least 1). */
    public static function minutesLeft(): int
    {
        return max(1, (int)ceil(RateLimiter::retryAfter('login_fail_email', '', self::WINDOW) / 60));
    }

    public static function clearFailures(string $email): void
    {
        RateLimiter::clear('login_fail_email', self::emailKey($email));
    }
}
