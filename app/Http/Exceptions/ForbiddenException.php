<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when access is denied.
 * HTTP 403 Forbidden.
 */
class ForbiddenException extends AppException
{
    protected int $statusCode = 403;
    protected string $errorCode = 'FORBIDDEN';

    public function __construct(
        string $message = 'Access denied',
        array $context = []
    ) {
        parent::__construct(
            $message,
            0,
            null,
            403,
            'You do not have permission to access this resource.',
            'FORBIDDEN',
            $context,
            true
        );
    }
}
