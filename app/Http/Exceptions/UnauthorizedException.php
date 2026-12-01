<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when authentication is required but not provided.
 * HTTP 401 Unauthorized.
 */
class UnauthorizedException extends AppException
{
    protected int $statusCode = 401;
    protected string $errorCode = 'UNAUTHORIZED';

    public function __construct(
        string $message = 'Authentication required',
        array $context = []
    ) {
        parent::__construct(
            $message,
            0,
            null,
            401,
            'Please sign in to continue.',
            'UNAUTHORIZED',
            $context,
            false
        );
    }
}
