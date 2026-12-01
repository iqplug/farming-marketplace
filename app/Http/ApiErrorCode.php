<?php

namespace IqpBox\Http;

/** Standard machine-readable API error codes. */
final class ApiErrorCode
{
    public const VALIDATION_FAILED = 'VALIDATION_FAILED';
    public const AUTH_REQUIRED = 'AUTH_REQUIRED';
    public const AUTH_INVALID = 'AUTH_INVALID';
    public const AUTH_FORBIDDEN = 'AUTH_FORBIDDEN';
    public const NOT_FOUND = 'NOT_FOUND';
    public const METHOD_NOT_ALLOWED = 'METHOD_NOT_ALLOWED';
    public const RATE_LIMITED = 'RATE_LIMITED';
    public const PAYMENT_FAILED = 'PAYMENT_FAILED';
    public const CONFLICT = 'CONFLICT';
    public const SERVICE_UNAVAILABLE = 'SERVICE_UNAVAILABLE';
    public const UNKNOWN_ACTION = 'UNKNOWN_ACTION';
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';

    public static function fromHttp(int $httpCode, ?string $hint = null): string
    {
        if ($hint !== null) {
            return $hint;
        }
        return match ($httpCode) {
            401 => self::AUTH_REQUIRED,
            403 => self::AUTH_FORBIDDEN,
            404 => self::NOT_FOUND,
            405 => self::METHOD_NOT_ALLOWED,
            409 => self::CONFLICT,
            429 => self::RATE_LIMITED,
            402 => self::PAYMENT_FAILED,
            503 => self::SERVICE_UNAVAILABLE,
            default => self::VALIDATION_FAILED,
        };
    }
}
