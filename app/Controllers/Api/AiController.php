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
        if (!isLoggedIn()) {
            JsonResponse::failure('Sign in to ask the AI advisor.', 401, [], ApiErrorCode::AUTH_REQUIRED);
        }
        if ($error = AiRequestValidator::action($action)) {
            JsonResponse::failure($error, 400, [], ApiErrorCode::UNKNOWN_ACTION);
        }
        if ($error = AiRequestValidator::prompt($_POST, $action)) {
            JsonResponse::validationFailure($error);
        }
        if (!rateLimit('ai_user_' . (int)(auth()['id'] ?? 0), 20, 3600)) {
            JsonResponse::failure('You have used the AI advisor 20 times this hour. Try again later.', 429, [], ApiErrorCode::RATE_LIMITED);
        }

        try {
            $result = $this->ai->handle($action, $_POST, auth() ?: []);
            JsonResponse::success(is_array($result) ? $result : ['data' => $result]);
        } catch (\InvalidArgumentException $e) {
            JsonResponse::validationFailure($e->getMessage());
        } catch (\PDOException $e) {
            // Security audit (December 2026): PDOException is a RuntimeException; its text names tables and SQL, so log it
            // and show a plain message instead of passing it on like the user-facing RuntimeExceptions below.
            error_log(static::class . ': ' . $e->getMessage());
            JsonResponse::failure('Something went wrong. Please try again.', 500, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        } catch (\RuntimeException $e) {
            JsonResponse::failure($e->getMessage(), 503, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        } catch (\Throwable $e) {
            LoggerService::get()->error('AiController: ' . $e->getMessage(), ['action' => $action]);
            JsonResponse::failure('Internal server error.', 500, [], ApiErrorCode::INTERNAL_ERROR);
        }
    }
}
