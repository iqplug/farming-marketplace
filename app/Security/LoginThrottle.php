<?php

namespace IqpBox\Security;

final class LoginThrottle
{
    public static function attempt(string $scope, int $max = 10, int $window = 300): bool
    {
        $key = $scope . '_' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return rateLimit($key, $max, $window);
    }

    public static function recordFailure(string $email): void
    {
        $key = 'login_fail_' . md5(strtolower(trim($email)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $_SESSION[$key] = ($_SESSION[$key] ?? 0) + 1;
        $_SESSION[$key . '_at'] = time();
    }

    public static function isLocked(string $email, int $maxFailures = 5, int $lockMinutes = 15): bool
    {
        $key = 'login_fail_' . md5(strtolower(trim($email)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $count = (int)($_SESSION[$key] ?? 0);
        $at = (int)($_SESSION[$key . '_at'] ?? 0);
        if ($count < $maxFailures) {
            return false;
        }
        return (time() - $at) < ($lockMinutes * 60);
    }

    public static function clearFailures(string $email): void
    {
        $key = 'login_fail_' . md5(strtolower(trim($email)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        unset($_SESSION[$key], $_SESSION[$key . '_at']);
    }
}
