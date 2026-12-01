<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ApiContext;
use IqpBox\Http\ApiErrorCode;

/**
 * Standard JSON API envelope.
 * Backward compatible: success payload keys remain at top level for SPA clients.
 */
final class JsonResponse
{
    public static function success(array $payload = [], int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(
            ['success' => true],
            $payload,
            ['meta' => ApiContext::meta(true)]
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function failure(
        string $message,
        int $code = 400,
        array $extra = [],
        ?string $errorCode = null,
    ): never {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(
            [
                'success' => false,
                'message' => $message,
                'code' => $errorCode ?? ApiErrorCode::fromHttp($code),
            ],
            $extra,
            ['meta' => ApiContext::meta(true)]
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** @param array<string,mixed> $errors Field-level validation errors */
    public static function validationFailure(string $message, array $errors = []): never
    {
        self::failure($message, 422, ['errors' => $errors], ApiErrorCode::VALIDATION_FAILED);
    }

    public static function raw(array $payload, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        if (!isset($payload['meta'])) {
            $payload['meta'] = ApiContext::meta(true);
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
