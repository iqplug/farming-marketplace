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
        header_remove('X-Powered-By');
        // The old browser XSS filter is gone from current browsers and could be abused in old ones; "0" is the advice.
        header('X-XSS-Protection: 0');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        // microphone=(self): the IQP assistant's voice input (speech recognition) needs it on our own pages (checkup F-01).
        // geolocation=(self): IQP Rider checkout pins, rider app and handover GPS (v15.0); no other site may ask
        header('Permissions-Policy: camera=(self), microphone=(self), geolocation=(self), payment=(), usb=()');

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
            "script-src 'self' " . (self::legacyInline() ? "'unsafe-inline' " : '') . "'wasm-unsafe-eval' https://static.cloudflareinsights.com https://www.instagram.com https://platform.instagram.com https://js.paystack.co https://checkout.flutterwave.com",
            "connect-src 'self' blob: " . self::realtimeOrigin() . "https://www.instagram.com",
            "frame-src https://www.instagram.com https://checkout.paystack.com https://checkout.flutterwave.com https://www.youtube-nocookie.com https://www.facebook.com https://www.tiktok.com https://platform.twitter.com",
        ];

        $csp = implode('; ', $directives) . ';';
        if ($report = getenv('CSP_REPORT_URI')) {
            $csp .= ' report-uri ' . $report . ';';
        }
        return $csp;
    }

    /**
     * The marketplace and Farm World run no inline script, so injected script cannot run there (checkup F-04).
     * Since v15.13 the admin area and pages/ run no inline script either.
     */
    private static function legacyInline(): bool
    {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        // v15.13: the admin and pages/ no longer use inline scripts or onclick (assets/js/admin-ui.js), so only the
        // command line keeps the old allowance.
        return PHP_SAPI === 'cli';
    }

    private static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
            // behind Cloudflare the origin may be reached over plain HTTP; the visitor's own connection is what HSTS is about
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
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
