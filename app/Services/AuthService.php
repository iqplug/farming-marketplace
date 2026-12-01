<?php

namespace IqpBox\Services;

use IqpBox\Events\UserLoggedIn;
use IqpBox\Models\UserSession;
use IqpBox\Repositories\EnquiryRepository;
use IqpBox\Repositories\PasswordResetRepository;
use IqpBox\Repositories\UserRepository;
use IqpBox\Security\LoginThrottle;
use IqpBox\Security\PasswordPolicy;
use IqpBox\Security\SessionManager;
use IqpBox\Validators\AuthValidator;
use IqpBox\Validators\ContactValidator;
use IqpBox\Services\LoggerService;

final class AuthService
{
    public function __construct(
        private UserRepository $users = new UserRepository(),
        private PasswordResetRepository $resets = new PasswordResetRepository(),
        private EnquiryRepository $enquiries = new EnquiryRepository(),
    ) {
    }

    public function login(array $input): UserSession
    {
        if ($error = AuthValidator::loginCredentials($input)) {
            throw new \InvalidArgumentException($error);
        }

        $email = strtolower(trim($input['email']));
        if (LoginThrottle::isLocked($email)) {
            throw new \RuntimeException('Too many attempts. Try again in ' . LoginThrottle::minutesLeft() . ' minutes.');
        }
        if (!LoginThrottle::attempt('login', 30, 300)) {
            throw new \RuntimeException('Too many attempts. Try again in 5 minutes.');
        }

        $user = $this->users->findByEmail($email);
        if (!$user || !password_verify((string)$input['password'], (string)$user['password'])) {
            LoginThrottle::recordFailure($email);
            LoggerService::get()->failedLogin($email, 'invalid_credentials');
            throw new \InvalidArgumentException('Invalid email or password.');
        }
        if (strtolower((string)$user['status']) !== 'active') {
            throw new \RuntimeException('Account suspended. Contact support.');
        }

        LoginThrottle::clearFailures($email);

        $session = UserSession::fromRow($user);
        $this->establishSession($session);
        logActivity('login', 'User: ' . $session->name);
        new UserLoggedIn($session->id, $session->email);

        return $session;
    }

    public function register(array $input): UserSession
    {
        if ($error = AuthValidator::registerInput($input)) {
            throw new \InvalidArgumentException($error);
        }

        if (!LoginThrottle::attempt('register', 10, 3600)) {
            throw new \RuntimeException('Too many sign-ups from this connection. Try again in an hour.');
        }
        $name = sanitize($input['name']);
        $email = strtolower(trim($input['email']));
        $role = AuthValidator::registerRole($input);
        if ($this->users->emailExists($email)) {
            throw new \InvalidArgumentException('An account with this email already exists.');
        }

        $hash = PasswordPolicy::hash((string)$input['password']);
        $avatar = AuthValidator::avatarForRole($role);
        $id = (int)$this->users->create($name, $email, $hash, $role, $avatar);

        $session = new UserSession($id, $name, $email, $role, $avatar);
        $this->establishSession($session);
        logActivity('register', 'User: ' . $name);

        return $session;
    }

    public function logout(): void
    {
        logActivity('logout', 'User signed out');
        session_unset();
        session_destroy();
    }

    public function forgotPassword(array $input): void
    {
        if ($error = AuthValidator::forgotEmail($input)) {
            throw new \InvalidArgumentException($error);
        }

        $email = strtolower(trim($input['email']));
        if (!LoginThrottle::attempt('forgot', 5, 3600) || !\IqpBox\Security\RateLimiter::hit('forgot_email', $email, 3, 3600)) {
            throw new \RuntimeException('Too many reset requests. Try again in an hour.');
        }
        $user = $this->users->findByEmail($email);
        if ($user && dbTableExists('password_resets')) {
            $token = bin2hex(random_bytes(24));
            $expires = date('Y-m-d H:i:s', time() + 3600);
            $this->resets->deleteForUser((int)$user['id']);
            $this->resets->create((int)$user['id'], $token, $expires);
            $resetUrl = rtrim(SITE_URL, '/') . '/?reset_token=' . rawurlencode($token);
            sendEmail(
                $user['email'],
                'Reset your IQP Farms password',
                "Hello {$user['name']},\n\nClick to reset your password:\n\n{$resetUrl}\n\nExpires in 1 hour.\n\n— IQP Farms Limited"
            );
        }
    }

    public function resetPassword(array $input): void
    {
        if ($error = AuthValidator::resetPassword($input)) {
            throw new \InvalidArgumentException($error);
        }
        if (!dbTableExists('password_resets')) {
            throw new \RuntimeException('Password reset is unavailable.');
        }

        $token = sanitize($input['token'] ?? '');
        $reset = $this->resets->findValid($token);
        if (!$reset) {
            throw new \InvalidArgumentException('Reset link is invalid or expired.');
        }

        $hash = PasswordPolicy::hash((string)$input['password']);
        $this->users->updatePassword((int)$reset['user_id'], $hash);
        $this->resets->deleteForUser((int)$reset['user_id']);
        sendEmail(
            $reset['email'],
            'Password changed',
            'Your IQP Farms password has been updated. If this was not you, contact us immediately.'
        );
    }

    public function currentUser(): ?UserSession
    {
        if (!isLoggedIn()) {
            return null;
        }
        $user = auth();
        return new UserSession(
            (int)$user['id'],
            (string)$user['name'],
            (string)$user['email'],
            (string)$user['role'],
            (string)($user['avatar'] ?? '👤'),
        );
    }

    public function submitContact(array $input): void
    {
        if ($error = ContactValidator::enquiry($input)) {
            throw new \InvalidArgumentException($error);
        }
        $data = ContactValidator::normalized($input);
        $this->enquiries->create($data['name'], $data['email'], $data['subject'], $data['message']);
        sendEmail(
            getenv('ADMIN_EMAIL') ?: getenv('SUPPORT_EMAIL') ?: 'admin@iqpbox.com',
            'New Enquiry: ' . $data['subject'],
            "From: {$data['name']} <{$data['email']}>\n\n{$data['message']}"
        );
    }

    private function establishSession(UserSession $session): void
    {
        unset($_SESSION['2fa_ok']);   // a new sign-in never inherits another account's two-step pass
        SessionManager::regenerate();
        $_SESSION['user'] = $session->toArray();
    }
}
