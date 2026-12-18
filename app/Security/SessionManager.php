<?php

namespace IqpBox\Security;

final class SessionManager
{
    public static function configure(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $lifetime = (int)(getenv('SESSION_LIFETIME') ?: 7200);
        $secure = self::isHttps();

        session_name(getenv('SESSION_NAME') ?: 'IQPBOX_SESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        if ($secure) {
            ini_set('session.cookie_secure', '1');
        }
        ini_set('session.gc_maxlifetime', (string)$lifetime);
    }

    public static function start(): void
    {
        self::configure();
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        self::enforceTimeout();
        self::touch();
    }

    public static function enforceTimeout(): void
    {
        $lifetime = (int)(getenv('SESSION_LIFETIME') ?: 7200);
        $last = (int)($_SESSION['_last_activity'] ?? 0);
        $now = time();

        if ($last > 0 && ($now - $last) > $lifetime) {
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', $now - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
            }
            session_destroy();
            session_start();
            $_SESSION['_last_activity'] = $now;
            return;
        }

        $_SESSION['_last_activity'] = $now;
    }

    public static function touch(): void
    {
        $_SESSION['_last_activity'] = time();
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) session_regenerate_id(true);   // (no session in CLI tests)
        self::touch();
    }

    private static function isHttps(): bool
    {
        return self::isHttpsFor($_SERVER);
    }

    /** HTTPS directly, or via a trusted proxy (Cloudflare) that says so. */
    public static function isHttpsFor(array $server): bool
    {
        if ((!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') || (int)($server['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        return strtolower((string)($server['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https' && ClientIp::fromTrustedProxy($server);
    }
}
