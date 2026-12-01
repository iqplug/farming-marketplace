<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when rate limit is exceeded.
 * HTTP 429 Too Many Requests.
 */
class RateLimitException extends AppException
{
    protected int $statusCode = 429;
    protected string $errorCode = 'RATE_LIMIT_EXCEEDED';

    public function __construct(
        int $retryAfter = 60,
        string $message = 'Rate limit exceeded',
        array $context = []
    ) {
        parent::__construct(
            $message,
            0,
            null,
            429,
            "Too many requests. Please try again in {$retryAfter} seconds.",
            'RATE_LIMIT_EXCEEDED',
            array_merge(['retry_after' => $retryAfter], $context),
            true
        );
    }
}
