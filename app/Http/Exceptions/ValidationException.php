<?php

namespace IqpBox\Http\Exceptions;

/**
 * Thrown when validation fails.
 * HTTP 422 Unprocessable Entity.
 */
class ValidationException extends AppException
{
    protected int $statusCode = 422;
    protected string $errorCode = 'VALIDATION_ERROR';
    protected array $errors = [];

    public function __construct(
        string $message = 'Validation failed',
        array $errors = [],
        array $context = []
    ) {
        $this->errors = $errors;
        parent::__construct(
            $message,
            0,
            null,
            422,
            'Please check the errors below and try again.',
            'VALIDATION_ERROR',
            array_merge(['validation_errors' => $errors], $context),
            true
        );
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function toArray(): array
    {
        $arr = parent::toArray();
        $arr['errors'] = $this->errors;
        return $arr;
    }
}
