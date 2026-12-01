<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Services\AiService;
use IqpBox\Services\LoggerService;
use IqpBox\Validators\AiRequestValidator;

final class AiController
{
    public function __construct(
        private AiService $ai = new AiService(),
    ) {
    }

    public function handlePost(string $action): void
    {
        if ($error = AiRequestValidator::action($action)) {
            JsonResponse::failure($error, 400, [], ApiErrorCode::UNKNOWN_ACTION);
        }
        if ($error = AiRequestValidator::prompt($_POST, $action)) {
            JsonResponse::validationFailure($error);
        }
        if (!rateLimit('ai_api_' . ($_SERVER['REMOTE_ADDR'] ?? ''), 20, 60)) {
            JsonResponse::failure('Too many requests. Wait 60 seconds.', 429, [], ApiErrorCode::RATE_LIMITED);
        }

        try {
            $result = $this->ai->handle($action, $_POST, auth() ?: []);
            JsonResponse::success(is_array($result) ? $result : ['data' => $result]);
        } catch (\InvalidArgumentException $e) {
            JsonResponse::validationFailure($e->getMessage());
        } catch (\RuntimeException $e) {
            JsonResponse::failure($e->getMessage(), 503, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        } catch (\Throwable $e) {
            LoggerService::get()->error('AiController: ' . $e->getMessage(), ['action' => $action]);
            JsonResponse::failure('Internal server error.', 500, [], ApiErrorCode::INTERNAL_ERROR);
        }
    }
}
