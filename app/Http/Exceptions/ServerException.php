<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when an unexpected server error occurs.
 * HTTP 500 Internal Server Error.
 */
class ServerException extends AppException
{
    protected int $statusCode = 500;
    protected string $errorCode = 'INTERNAL_ERROR';

    public function __construct(
        string $message = 'Internal server error',
        array $context = [],
        ?\Throwable $previous = null
    ) {
        parent::__construct(
            $message,
            0,
            $previous,
            500,
            'An unexpected error occurred. Our team has been notified. Please try again later.',
            'INTERNAL_ERROR',
            $context,
            true
        );
    }
}
