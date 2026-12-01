<?php

namespace IqpBox\Http;

use IqpBox\Http\Exceptions\{
    ValidationException,
    NotFoundException,
    ForbiddenException,
    UnauthorizedException,
    TokenExpiredException,
    RateLimitException,
    ServerException
};

/**
 * Shortcut helpers for throwing HTTP exceptions.
 * Usage: throw abort(404, 'Product not found');
 */

/**
 * Abort with HTTP error.
 * @throws ValidationException|NotFoundException|ForbiddenException|UnauthorizedException|TokenExpiredException|RateLimitException|ServerException
 */
function abort(int $statusCode, string $message = '', array $context = []): never
{
    match ($statusCode) {
        400 => throw new ValidationException($message, [], $context),
        401 => throw new UnauthorizedException($message, $context),
        403 => throw new ForbiddenException($message, $context),
        404 => throw new NotFoundException('Resource', '', $context),
        419 => throw new TokenExpiredException($message, $context),
        422 => throw new ValidationException($message, [], $context),
        429 => throw new RateLimitException(60, $message, $context),
        default => throw new ServerException($message, $context),
    };
}

/**
 * Throw validation exception with field errors.
 */
function abortValidation(string $message, array $errors, array $context = []): never
{
    throw new ValidationException($message, $errors, $context);
}

/**
 * Throw not found exception.
 */
function abortNotFound(string $resource = 'Resource', string $identifier = '', array $context = []): never
{
    throw new NotFoundException($resource, $identifier, $context);
}

/**
 * Throw forbidden exception.
 */
function abortForbidden(string $message = 'Access denied', array $context = []): never
{
    throw new ForbiddenException($message, $context);
}

/**
 * Throw unauthorized exception.
 */
function abortUnauthorized(string $message = 'Authentication required', array $context = []): never
{
    throw new UnauthorizedException($message, $context);
}

/**
 * Throw token expired exception.
 */
function abortTokenExpired(string $message = 'Token expired', array $context = []): never
{
    throw new TokenExpiredException($message, $context);
}

/**
 * Throw rate limit exception.
 */
function abortRateLimit(int $retryAfter = 60, array $context = []): never
{
    throw new RateLimitException($retryAfter, 'Rate limit exceeded', $context);
}

/**
 * Throw server error exception.
 */
function abortServerError(string $message = 'Internal server error', array $context = [], ?\Throwable $previous = null): never
{
    throw new ServerException($message, $context, $previous);
}
