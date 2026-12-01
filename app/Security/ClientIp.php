<?php

namespace IqpBox\Security;

/**
 * The visitor's real IP address. Behind Cloudflare, REMOTE_ADDR is a Cloudflare edge, so the visitor's address is
 * taken from CF-Connecting-IP — but only when the request really comes from a Cloudflare range, so it cannot be forged.
 * This class is the only place in the app that reads REMOTE_ADDR.
 */
final class ClientIp
{
    private static ?array $ranges = null;

    public static function get(?array $server = null): string
    {
        $server ??= $_SERVER;
        $remote = (string)($server['REMOTE_ADDR'] ?? '');
        if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
            return '0.0.0.0';
        }
        $cf = trim((string)($server['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP) !== false && self::isCloudflare($remote)) {
            return $cf;
        }
        return $remote;
    }

    public static function fromTrustedProxy(?array $server = null): bool
    {
        $server ??= $_SERVER;
        $remote = (string)($server['REMOTE_ADDR'] ?? '');
        return filter_var($remote, FILTER_VALIDATE_IP) !== false && self::isCloudflare($remote);
    }

    public static function isCloudflare(string $ip): bool
    {
        if (self::$ranges === null) {
            $f = dirname(__DIR__, 2) . '/config/cloudflare_ips.php';
            self::$ranges = is_file($f) ? (array)require $f : ['v4' => [], 'v6' => []];
        }
        $list = str_contains($ip, ':') ? (self::$ranges['v6'] ?? []) : (self::$ranges['v4'] ?? []);
        foreach ($list as $cidr) {
            if (self::inCidr($ip, $cidr)) {
                return true;
            }
        }
        return false;
    }

    public static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        $a = @inet_pton($ip);
        $b = @inet_pton((string)$net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        $bits = $bits === null ? strlen($a) * 8 : (int)$bits;
        $full = intdiv($bits, 8);
        if (substr($a, 0, $full) !== substr($b, 0, $full)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($a[$full]) & $mask) === (ord($b[$full]) & $mask);
    }
}
