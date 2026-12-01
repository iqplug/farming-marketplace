<?php

namespace IqpBox\Http;

/** Per-request API metadata (version, correlation id, timing). */
final class ApiContext
{
    public const DEFAULT_VERSION = '1.0';

    private static bool $started = false;
    private static string $version = self::DEFAULT_VERSION;
    private static string $requestId = '';
    private static string $routeName = '';
    private static float $startTime = 0.0;

    public static function start(string $routeName = '', ?string $version = null): void
    {
        if (self::$started) {
            return;
        }
        self::$started = true;
        self::$routeName = $routeName;
        self::$version = $version ?? self::detectVersion();
        self::$requestId = self::generateRequestId();
        self::$startTime = microtime(true);
    }

    public static function version(): string
    {
        return self::$version;
    }

    public static function requestId(): string
    {
        if (self::$requestId === '') {
            self::$requestId = self::generateRequestId();
        }
        return self::$requestId;
    }

    public static function routeName(): string
    {
        return self::$routeName;
    }

    public static function durationMs(): int
    {
        if (self::$startTime <= 0) {
            return 0;
        }
        return (int) round((microtime(true) - self::$startTime) * 1000);
    }

    /** @return array{api_version:string,request_id:string,route?:string,duration_ms?:int} */
    public static function meta(bool $includeDuration = false): array
    {
        $meta = [
            'api_version' => self::$version,
            'request_id' => self::requestId(),
        ];
        if (self::$routeName !== '') {
            $meta['route'] = self::$routeName;
        }
        if ($includeDuration) {
            $meta['duration_ms'] = self::durationMs();
        }
        return $meta;
    }

    private static function detectVersion(): string
    {
        $header = $_SERVER['HTTP_X_API_VERSION'] ?? '';
        if ($header !== '' && preg_match('/^v?(\d+(?:\.\d+)?)$/', $header, $m)) {
            return $m[1];
        }
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (preg_match('#/api/v(\d+(?:\.\d+)?)/#', $uri, $m)) {
            return $m[1];
        }
        return self::DEFAULT_VERSION;
    }

    private static function generateRequestId(): string
    {
        return bin2hex(random_bytes(8));
    }
}
