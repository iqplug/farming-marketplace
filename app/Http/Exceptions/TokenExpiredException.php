<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when CSRF or session token has expired.
 * HTTP 419 Session Expired.
 */
class TokenExpiredException extends AppException
{
    protected int $statusCode = 419;
    protected string $errorCode = 'TOKEN_EXPIRED';

    public function __construct(
        string $message = 'Token expired',
        array $context = []
    ) {
        parent::__construct(
            $message,
            0,
            null,
            419,
            'Your session has expired. Please refresh and try again.',
            'TOKEN_EXPIRED',
            array_merge(['token_type' => 'csrf'], $context),
            false
        );
    }
}
