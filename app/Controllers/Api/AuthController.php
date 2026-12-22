<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Services\LoginVerifyService as LV;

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
        // Security audit (December 2026): every POST here needs the session's token, so another site cannot sign a
        // visitor in to its own account (login CSRF) or send forms in their name. "me" hands out the token.
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $action !== 'me') {
            verifyCsrf();
        }

        try {
            match ($action) {
                'login' => $this->login(),
                'login_code' => $this->loginCode(),
                'login_code_resend' => $this->loginCodeResend(),
                'countries' => JsonResponse::success(['countries' => \IqpBox\Support\Phone::countries()]),
                'phone_state' => $this->phoneState(),
                'phone_change' => $this->phoneChange(),
                'phone_send' => $this->phoneSend(),
                'phone_verify' => $this->phoneVerify(),
                'sms_2fa' => $this->smsTwoFactor(),
                'verify_state' => JsonResponse::success(['verify' => LV::state((int)$this->signedIn()['id'])]),
                'verify_method' => $this->verifyMethod(),
                'verify_app_start' => JsonResponse::success(LV::appStart((int)$this->signedIn()['id'])),
                'verify_app_confirm' => $this->verifyAppConfirm(),
                'verify_forget' => $this->verifyForget(),
                'register' => $this->register(),
                'logout' => $this->logout(),
                'forgot', 'forgot_password' => $this->forgot(),
                'reset', 'reset_password' => $this->reset(),
                'me' => $this->me(),
                'contact' => $this->contact(),
                // v15.13 Face ID / fingerprint (passkeys)
                'passkey_login_options' => JsonResponse::success(['options' => \IqpBox\Services\PasskeyService::loginOptions()]),
                'passkey_login' => $this->passkeyLogin(),
                'passkey_register_options' => JsonResponse::success(['options' => \IqpBox\Services\PasskeyService::registerOptions($this->signedIn())]),
                'passkey_register' => JsonResponse::success(['passkeys' => \IqpBox\Services\PasskeyService::register($this->signedIn(), $_POST), 'message' => 'Passkey added. Next time, sign in with your face or finger.']),
                'passkey_list' => JsonResponse::success(['passkeys' => \IqpBox\Services\PasskeyService::list((int)$this->signedIn()['id']), 'ready' => \IqpBox\Services\PasskeyService::ready()]),
                'passkey_remove' => JsonResponse::success(['passkeys' => \IqpBox\Services\PasskeyService::remove((int)$this->signedIn()['id'], (int)($_POST['id'] ?? 0)), 'message' => 'Passkey removed.']),
                'social_providers' => JsonResponse::success(['providers' => \IqpBox\Services\SocialLoginService::providers()]),
                'social_connected' => JsonResponse::success(['connected' => \IqpBox\Services\SocialLoginService::connected((int)$this->signedIn()['id'])]),
                default => JsonResponse::failure('Unknown action.', 400, [], ApiErrorCode::UNKNOWN_ACTION),
            };
        } catch (\IqpBox\Services\NeedsCodeException $e) {
            JsonResponse::success(['need_code' => true, 'sent_to' => $e->sentTo, 'method' => $e->method, 'message' => $e->getMessage(), 'csrf_token' => csrfToken()]);
        } catch (\DomainException $e) {
            JsonResponse::failure($e->getMessage(), 400, [], ApiErrorCode::VALIDATION_FAILED);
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
        JsonResponse::success(['user' => $session->toArray(), 'phone' => $this->auth->phoneState($session->id), 'csrf_token' => csrfToken()]);
    }

    private function passkeyLogin(): void
    {
        $session = $this->auth->loginWithPasskey($_POST);
        JsonResponse::success(['user' => $session->toArray(), 'phone' => $this->auth->phoneState($session->id), 'csrf_token' => csrfToken()]);
    }

    private function loginCode(): void
    {
        $session = $this->auth->loginWithCode($_POST);
        JsonResponse::success(['user' => $session->toArray(), 'phone' => $this->auth->phoneState($session->id), 'csrf_token' => csrfToken()]);
    }

    private function loginCodeResend(): void
    {
        $sent = $this->auth->resendLoginCode((string)($_POST['channel'] ?? 'sms'));
        JsonResponse::success(['sent_to' => $sent['to'], 'channel' => $sent['channel'], 'message' => 'New code sent to ' . $sent['to'] . '.']);
    }

    private function register(): void
    {
        $session = $this->auth->register($_POST);
        JsonResponse::success(['user' => $session->toArray(), 'phone' => $this->auth->phoneState($session->id), 'csrf_token' => csrfToken()]);
    }

    private function signedIn(): array
    {
        $u = isLoggedIn() ? auth() : null;
        if (!$u) JsonResponse::failure('Sign in first.', 401, [], ApiErrorCode::AUTH_REQUIRED);
        return $u;
    }

    private function phoneState(): void
    {
        $u = $this->signedIn();
        JsonResponse::success(['phone' => $this->auth->phoneState((int)$u['id']), 'countries' => \IqpBox\Support\Phone::countries()]);
    }

    private function phoneChange(): void
    {
        $u = $this->signedIn();
        $r = $this->auth->changePhone((int)$u['id'], $_POST);
        JsonResponse::success(['phone' => $this->auth->phoneState((int)$u['id']), 'message' => !empty($r['already']) ? 'That number is already confirmed.' : 'Code sent to ' . $r['to'] . '.']);
    }

    private function phoneSend(): void
    {
        $u = $this->signedIn();
        $r = $this->auth->sendVerifyCode((int)$u['id']);
        JsonResponse::success(['message' => 'Code sent to ' . $r['to'] . '.']);
    }

    private function phoneVerify(): void
    {
        $u = $this->signedIn();
        $this->auth->confirmPhone((int)$u['id'], (string)($_POST['code'] ?? ''), (string)($u['role'] ?? ''));
        JsonResponse::success(['phone' => $this->auth->phoneState((int)$u['id']), 'message' => 'Phone number confirmed.']);
    }

    // ── v15.3 login verification settings (Dashboard → Account → Sign-in security) ──
    private function verifyMethod(): void
    {
        $u = $this->signedIn();
        LV::setMethod((int)$u['id'], (string)($_POST['method'] ?? ''), (string)($_POST['password'] ?? ''));
        JsonResponse::success(['verify' => LV::state((int)$u['id']), 'message' => 'Saved.']);
    }

    private function verifyAppConfirm(): void
    {
        $u = $this->signedIn();
        LV::appConfirm((int)$u['id'], (string)($_POST['code'] ?? ''));
        JsonResponse::success(['verify' => LV::state((int)$u['id']), 'message' => 'Authenticator app is set up. You will use it for sign-in codes.']);
    }

    private function verifyForget(): void
    {
        $u = $this->signedIn();
        $id = (int)($_POST['device'] ?? 0);
        LV::forget((int)$u['id'], $id ?: null);
        JsonResponse::success(['verify' => LV::state((int)$u['id']), 'message' => $id ? 'That device will be asked for a code next time.' : 'Every device will be asked for a code next time.']);
    }

    private function smsTwoFactor(): void
    {
        $u = $this->signedIn();
        $on = in_array((string)($_POST['on'] ?? ''), ['1', 'true', 'on'], true);
        $this->auth->setSmsTwoFactor((int)$u['id'], $on);
        JsonResponse::success(['phone' => $this->auth->phoneState((int)$u['id']), 'message' => $on ? 'Sign-in codes are on.' : 'Sign-in codes are off.']);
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
                'phone' => $this->auth->phoneState($user->id),
                'csrf_token' => csrfToken(),
            ]);
        }
        // A guest is a normal state, not an error: no 401 on every first page load.
        JsonResponse::success(['user' => null, 'csrf_token' => csrfToken(), 'legal_version' => \IqpBox\Support\Legal::VERSION]);
    }

    private function contact(): void
    {
        $this->auth->submitContact($_POST);
        JsonResponse::success(['message' => 'Message sent. We will reply by email.']);
    }
}
