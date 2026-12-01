<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when a resource is not found.
 * HTTP 404 Not Found.
 */
class NotFoundException extends AppException
{
    protected int $statusCode = 404;
    protected string $errorCode = 'NOT_FOUND';

    public function __construct(
        string $resource = 'Resource',
        string $identifier = '',
        array $context = []
    ) {
        $msg = $identifier ? "{$resource} '{$identifier}' not found." : "{$resource} not found.";
        parent::__construct(
            $msg,
            0,
            null,
            404,
            'The page or resource you requested could not be found.',
            'NOT_FOUND',
            array_merge(['resource' => $resource, 'identifier' => $identifier], $context),
            false
        );
    }
}
