<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Routing\MiddlewareInterface;

final class ThrottleMiddleware implements MiddlewareInterface
{
    public function __construct(
        private string $key,
        private int $max = 10,
        private int $window = 60,
    ) {
    }

    public static function make(string $key, int $max = 10, int $window = 60): self
    {
        return new self($key, $max, $window);
    }

    public function handle(callable $next): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        if (!rateLimit($this->key . '_' . $ip, $this->max, $this->window)) {
            JsonResponse::failure(
                'Too many requests. Please wait and try again.',
                429,
                [],
                ApiErrorCode::RATE_LIMITED
            );
        }
        $next();
    }
}
