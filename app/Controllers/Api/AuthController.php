<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Services\AuthService;
use IqpBox\Services\LoggerService;

final class AuthController
{
    public function __construct(
        private AuthService $auth = new AuthService(),
    ) {
    }

    public function handle(string $action): void
    {
        if ($action === '') {
            JsonResponse::failure('Action is required.', 400, [], ApiErrorCode::VALIDATION_FAILED);
        }

        try {
            match ($action) {
                'login' => $this->login(),
                'register' => $this->register(),
                'logout' => $this->logout(),
                'forgot', 'forgot_password' => $this->forgot(),
                'reset', 'reset_password' => $this->reset(),
                'me' => $this->me(),
                'contact' => $this->contact(),
                default => JsonResponse::failure('Unknown action.', 400, [], ApiErrorCode::UNKNOWN_ACTION),
            };
        } catch (\InvalidArgumentException $e) {
            $http = 400;
            $code = ApiErrorCode::VALIDATION_FAILED;
            if ($e->getMessage() === 'Invalid email or password.') {
                $http = 401;
                $code = ApiErrorCode::AUTH_INVALID;
            }
            JsonResponse::failure($e->getMessage(), $http, [], $code);
        } catch (\PDOException $e) {
            // Security audit (December 2026): PDOException is a RuntimeException; its text names tables and SQL, so log it
            // and show a plain message instead of passing it on like the user-facing RuntimeExceptions below.
            error_log(static::class . ': ' . $e->getMessage());
            JsonResponse::failure('Something went wrong. Please try again.', 500, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        } catch (\RuntimeException $e) {
            $http = str_contains($e->getMessage(), 'Too many') ? 429 : 403;
            $code = $http === 429 ? ApiErrorCode::RATE_LIMITED : ApiErrorCode::AUTH_FORBIDDEN;
            if (str_contains($e->getMessage(), 'unavailable')) {
                $http = 503;
                $code = ApiErrorCode::SERVICE_UNAVAILABLE;
            }
            JsonResponse::failure($e->getMessage(), $http, [], $code);
        }
    }

    private function login(): void
    {
        $session = $this->auth->login($_POST);
        JsonResponse::success(['user' => $session->toArray(), 'csrf_token' => csrfToken()]);
    }

    private function register(): void
    {
        $session = $this->auth->register($_POST);
        JsonResponse::success(['user' => $session->toArray(), 'csrf_token' => csrfToken()]);
    }

    private function logout(): void
    {
        // Sign-out needs a POST with the security token (checked by the API stack), so a link cannot sign you out.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            header('Allow: POST');
            JsonResponse::failure('Use the Sign out button.', 405, [], ApiErrorCode::VALIDATION_FAILED);
        }
        $this->auth->logout();
        JsonResponse::success();
    }

    private function forgot(): void
    {
        $this->auth->forgotPassword($_POST);
        JsonResponse::success(['message' => 'If that email exists, a reset link has been sent.']);
    }

    private function reset(): void
    {
        $this->auth->resetPassword($_POST);
        JsonResponse::success(['message' => 'Password reset successfully. You can now sign in.']);
    }

    private function me(): void
    {
        $user = $this->auth->currentUser();
        if ($user) {
            JsonResponse::success([
                'user' => $user->toArray(),
                'csrf_token' => csrfToken(),
            ]);
        }
        // A guest is a normal state, not an error: no 401 on every first page load.
        JsonResponse::success(['user' => null, 'csrf_token' => csrfToken()]);
    }

    private function contact(): void
    {
        $this->auth->submitContact($_POST);
        JsonResponse::success(['message' => 'Message sent. We will reply by email.']);
    }
}
