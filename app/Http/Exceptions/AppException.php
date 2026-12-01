<?php

namespace IqpBox\Http\Exceptions;

use Exception;

/**
 * Base application exception.
 * All errors inherit from this to ensure unified handling.
 */
class AppException extends Exception
{
    /** HTTP status code */
    protected int $statusCode = 500;

    /** User-friendly message */
    protected string $userMessage = 'An unexpected error occurred. Please try again.';

    /** Machine-readable error code */
    protected string $errorCode = 'INTERNAL_ERROR';

    /** Additional context for logging */
    protected array $context = [];

    /** Whether to log this exception */
    protected bool $shouldLog = true;

    /** Whether to display details in development */
    protected bool $showDetails = false;

    public function __construct(
        string $message = '',
        int $code = 0,
        ?Exception $previous = null,
        int $statusCode = 500,
        string $userMessage = '',
        string $errorCode = 'INTERNAL_ERROR',
        array $context = [],
        bool $shouldLog = true
    ) {
        parent::__construct($message, $code, $previous);
        $this->statusCode = $statusCode;
        $this->userMessage = $userMessage ?: $message;
        $this->errorCode = $errorCode;
        $this->context = $context;
        $this->shouldLog = $shouldLog;
        $this->showDetails = getenv('APP_ENV') === 'development';
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getUserMessage(): string
    {
        return $this->userMessage;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getContext(): array
    {
        return $this->context;
    }

    public function shouldLog(): bool
    {
        return $this->shouldLog;
    }

    public function showDetails(): bool
    {
        return $this->showDetails;
    }

    public function toArray(): array
    {
        return [
            'code' => $this->errorCode,
            'message' => $this->userMessage,
            'status' => $this->statusCode,
            'details' => $this->showDetails ? $this->message : null,
            'context' => $this->showDetails ? $this->context : [],
        ];
    }
}
