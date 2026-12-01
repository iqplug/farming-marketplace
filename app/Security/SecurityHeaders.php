<?php

namespace IqpBox\Security;

final class SecurityHeaders
{
    public static function send(): void
    {
        if (headers_sent()) {
            return;
        }

        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        header('Content-Security-Policy: ' . self::csp());

        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function sendApi(): void
    {
        self::send();
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
    }

    private static function csp(): string
    {
        $directives = [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "img-src 'self' data: blob: https:",
            "font-src 'self' data: https://fonts.gstatic.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "script-src 'self' 'unsafe-inline' 'wasm-unsafe-eval' https://cdnjs.cloudflare.com https://static.cloudflareinsights.com https://www.instagram.com https://platform.instagram.com https://js.paystack.co https://checkout.flutterwave.com",
            "connect-src 'self' blob: " . self::realtimeOrigin() . "https://api.anthropic.com https://www.instagram.com",
            "frame-src https://www.instagram.com https://checkout.paystack.com https://checkout.flutterwave.com",
        ];

        $csp = implode('; ', $directives) . ';';
        if ($report = getenv('CSP_REPORT_URI')) {
            $csp .= ' report-uri ' . $report . ';';
        }
        return $csp;
    }

    private static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    }

    /** The Farm World realtime server (RT_URL, wss://...) so the browser may open its WebSocket. */
    private static function realtimeOrigin(): string
    {
        $u = (string)(getenv('RT_URL') ?: '');
        $p = $u !== '' ? parse_url($u) : false;
        if (!$p || empty($p['host']) || !in_array($p['scheme'] ?? '', ['ws', 'wss'], true)) return '';
        return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . (int)$p['port'] : '') . ' ';
    }
}
