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

    /** bcrypt (cost 12) of a random string nobody knows; only used to spend the same time on unknown emails. */
    private const DUMMY_HASH = '$2y$12$0lO.2qyn/XUu9W8EhDJ8LeZQvAEu.11wbaJvgyMQ.ohgHAyeHCfmC';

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
        // Security audit (December 2026): always run one bcrypt check, even for an unknown email, so the response
        // time does not reveal which emails have accounts. Old hashes (lower cost) are upgraded on a good sign-in.
        $stored = $user ? (string)$user['password'] : '';
        $ok = $user && $stored !== '' ? PasswordPolicy::verifyAndRehash((string)$input['password'], $stored) : null;
        if (!$user || $stored === '') {
            password_verify((string)$input['password'], self::DUMMY_HASH);
        }
        if ($ok !== null && $ok !== $stored) {
            $this->users->updatePassword((int)$user['id'], $ok);
        }
        if ($ok === null) {
            LoginThrottle::recordFailure($email);
            LoggerService::get()->failedLogin($email, 'invalid_credentials');
            throw new \InvalidArgumentException('Invalid email or password.');
        }
        if (strtolower((string)$user['status']) !== 'active') {
            throw new \RuntimeException('Account suspended. Contact support.');
        }

        // v15.3: a device not verified for this account in the last 30 days finishes with a code (email by default,
        // the authenticator app or a text if the user chose one). See LoginVerifyService and loginWithCode.
        if (LoginVerifyService::needed($user)) {
            SessionManager::regenerate();
            unset($_SESSION['user'], $_SESSION['2fa_ok']);
            $_SESSION['login_pending'] = ['uid' => (int)$user['id'], 'at' => time(), 'remember' => !isset($input['remember']) || !in_array((string)$input['remember'], ['0', 'false', ''], true)];
            try { $c = LoginVerifyService::challenge($user); }
            catch (\DomainException $e) { unset($_SESSION['login_pending']); throw new \RuntimeException($e->getMessage()); }
            throw new NeedsCodeException($c['to'], $c['method']);
        }

        LoginThrottle::clearFailures($email);
        return $this->finishLogin($user);
    }

    /** Second sign-in step: the code texted (or emailed) after a correct password. */
    public function loginWithCode(array $input): UserSession
    {
        $p = $_SESSION['login_pending'] ?? null;
        if (!is_array($p) || (time() - (int)($p['at'] ?? 0)) > PhoneCodeService::TTL) {
            unset($_SESSION['login_pending']);
            throw new \InvalidArgumentException('Your sign-in timed out. Enter your email and password again.');
        }
        $user = $this->users->findById((int)$p['uid']);
        if (!$user || strtolower((string)$user['status']) !== 'active') {
            unset($_SESSION['login_pending']);
            throw new \InvalidArgumentException('Your sign-in timed out. Enter your email and password again.');
        }
        if (!LoginVerifyService::verify($user, (string)($input['code'] ?? ''))) {
            LoginThrottle::recordFailure((string)$user['email']);
            throw new \InvalidArgumentException('That code is wrong or has expired. Check the latest message, or send a new code.');
        }
        $remember = isset($input['remember']) ? in_array((string)$input['remember'], ['1', 'true', 'on'], true) : !empty($p['remember']);
        unset($_SESSION['login_pending']);
        LoginThrottle::clearFailures((string)$user['email']);
        $session = $this->finishLogin($user);
        if ($remember) LoginVerifyService::trust((int)$user['id']);   // this browser is not asked again for 30 days
        return $session;
    }

    /** Send the sign-in code again, by text or by email. */
    public function resendLoginCode(string $channel): array
    {
        $p = $_SESSION['login_pending'] ?? null;
        if (!is_array($p) || (time() - (int)($p['at'] ?? 0)) > PhoneCodeService::TTL) {
            throw new \InvalidArgumentException('Your sign-in timed out. Enter your email and password again.');
        }
        $u = $this->users->findById((int)$p['uid']);
        if (!$u) throw new \InvalidArgumentException('Your sign-in timed out. Enter your email and password again.');
        $c = LoginVerifyService::challenge($u, $channel === 'sms' ? 'sms' : 'email');
        return ['channel' => $c['method'], 'to' => $c['to']];
    }

    /** v15.13 A passkey (Face ID, fingerprint) proved the person: no password and no emailed code needed. */
    public function loginWithPasskey(array $in): UserSession
    {
        $user = PasskeyService::login($in);
        LoginThrottle::clearFailures((string)$user['email']);
        return $this->finishLogin($user);
    }

    /** v15.13 Google, Facebook, Apple or TikTok proved the person (SocialLoginService checked the answer). */
    public function loginWithSocial(array $user): UserSession
    {
        if (strtolower((string)$user['status']) !== 'active') throw new \DomainException('This account cannot sign in. Contact support.');
        if (in_array($user['role'], ['admin', 'superadmin'], true)) throw new \DomainException('Admin accounts sign in with a password and a code.');
        return $this->finishLogin($user);
    }

    private function finishLogin(array $user): UserSession
    {
        $session = UserSession::fromRow($user);
        $this->establishSession($session);
        logActivity('login', 'User: ' . $session->name);
        new UserLoggedIn($session->id, $session->email);
        return $session;
    }

    /** Phone and country from a form: [international number, ISO country]. */
    public static function phoneFromInput(array $input): array
    {
        $country = strtoupper(trim((string)($input['country'] ?? 'NG')));
        if (!\IqpBox\Support\Phone::known($country)) {
            throw new \InvalidArgumentException('Choose your country for the phone number.');
        }
        $phone = \IqpBox\Support\Phone::e164((string)($input['phone'] ?? ''), $country);
        if ($phone === '') {
            throw new \InvalidArgumentException('Enter a valid phone number for the country you chose, or start it with + and the country code.');
        }
        return [$phone, $country];
    }

    /** Phone and sign-in code settings for the account page. */
    public function phoneState(int $userId): array
    {
        $u = \DB::fetch('SELECT phone, country, phone_verified_at, sms_2fa FROM users WHERE id=?', [$userId]) ?: [];
        $phone = (string)($u['phone'] ?? '');
        $intl = str_starts_with($phone, '+');
        return [
            'masked' => $intl ? \IqpBox\Support\Phone::mask($phone) : ($phone !== '' ? 'saved without country code' : ''),
            'country' => (string)($u['country'] ?? '') ?: ($intl ? \IqpBox\Support\Phone::countryOf($phone) : 'NG'),
            'verified' => $intl && !empty($u['phone_verified_at']),
            'sms_2fa' => (int)($u['sms_2fa'] ?? 0) === 1,
            'sms_ready' => PhoneCodeService::smsReady(),
        ];
    }

    /** Change the phone number (it then needs confirming again) and send a confirmation code. */
    public function changePhone(int $userId, array $input): array
    {
        [$phone, $country] = self::phoneFromInput($input);
        if (\DB::fetch('SELECT 1 x FROM users WHERE phone=? AND phone_verified_at IS NOT NULL AND id<>?', [$phone, $userId])) {
            throw new \InvalidArgumentException('This phone number is already confirmed on another account.');
        }
        $same = \DB::fetch('SELECT 1 x FROM users WHERE id=? AND phone=? AND phone_verified_at IS NOT NULL', [$userId, $phone]);
        if (!$same) {
            \DB::run('UPDATE users SET phone=?, country=?, phone_verified_at=NULL, sms_2fa=0 WHERE id=?', [$phone, $country, $userId]);
        }
        return $same ? ['already' => true] : $this->sendVerifyCode($userId);
    }

    public function sendVerifyCode(int $userId): array
    {
        try {
            return PhoneCodeService::issue($userId, 'verify');
        } catch (\DomainException $e) {
            throw new \InvalidArgumentException($e->getMessage());
        }
    }

    /** Confirm the phone with the texted code. */
    public function confirmPhone(int $userId, string $code, string $role): void
    {
        if (!PhoneCodeService::verify($userId, 'verify', $code)) {
            throw new \InvalidArgumentException('That code is wrong or has expired. Check the latest message, or send a new code.');
        }
        \DB::run('UPDATE users SET phone_verified_at=NOW() WHERE id=?', [$userId]);
    }

    /** Switch sign-in codes on or off. On needs a confirmed phone and working texts. */
    public function setSmsTwoFactor(int $userId, bool $on): void
    {
        if ($on) {
            $s = $this->phoneState($userId);
            if (!$s['sms_ready']) throw new \InvalidArgumentException('Text messages are not set up on this site yet.');
            if (!$s['verified']) throw new \InvalidArgumentException('Confirm your phone number first.');
        }
        \DB::run('UPDATE users SET sms_2fa=?, login_method=IF(?, "sms", IF(login_method="sms", "email", login_method)) WHERE id=?', [$on ? 1 : 0, $on ? 1 : 0, $userId]);
    }

    /** v15.3: a phone is optional for buyers and sellers (alerts, notifications and texted sign-in codes only). IQP Riders
     *  still need a confirmed phone so buyers can call them; the rider app uses this. */
    public static function phoneNotConfirmed(int $userId): ?string
    {
        if (!PhoneCodeService::smsReady()) return null;
        $u = \DB::fetch('SELECT phone, phone_verified_at FROM users WHERE id=?', [$userId]);
        if (!$u || empty($u['phone_verified_at']) || !str_starts_with((string)$u['phone'], '+')) {
            return 'Confirm your phone number first: Dashboard → Account → Phone.';
        }
        return null;
    }

    public function register(array $input): UserSession
    {
        if ($error = AuthValidator::registerInput($input)) {
            throw new \InvalidArgumentException($error);
        }
        if ($error = \IqpBox\Support\Legal::consentError($input['accept_terms'] ?? null)) {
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

        // v15.3: the phone number is optional (alerts, notifications, texted sign-in codes)
        [$phone, $country] = trim((string)($input['phone'] ?? '')) === '' ? [null, strtoupper(trim((string)($input['country'] ?? 'NG'))) ?: 'NG'] : self::phoneFromInput($input);
        if ($phone !== null && \DB::fetch('SELECT 1 x FROM users WHERE phone=? AND phone_verified_at IS NOT NULL', [$phone])) {
            throw new \InvalidArgumentException('This phone number is already confirmed on another account. Sign in to that account, or use a different number.');
        }

        $hash = PasswordPolicy::hash((string)$input['password']);
        $avatar = AuthValidator::avatarForRole($role);
        $id = (int)$this->users->create($name, $email, $hash, $role, $avatar);
        \DB::run('UPDATE users SET phone=?, country=?, terms_version=?, terms_accepted_at=NOW() WHERE id=?', [$phone, $country, \IqpBox\Support\Legal::VERSION, $id]);
        if ($phone !== null && PhoneCodeService::smsReady($phone)) {
            try { PhoneCodeService::issue($id, 'verify'); } catch (\DomainException $e) { /* the dashboard offers "Send the code again" */ }
        }

        $session = new UserSession($id, $name, $email, $role, $avatar);
        $this->establishSession($session);
        LoginVerifyService::trust($id);   // the browser that created the account is not asked for a code on its next sign-in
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
        // v15.19: while code sending is paused, or past 3 an hour for this email (any IP), no email goes out, and the
        // answer is the same as for any other request, so it never tells anyone whether the email has an account.
        if (\IqpBox\Security\OtpGuard::paused()) return;
        $user = $this->users->findByEmail($email);
        if ($user && dbTableExists('password_resets')) {
            try { $slot = \IqpBox\Security\OtpGuard::reserve('reset', 'email', $email); }
            catch (\DomainException $e) { error_log('password reset not sent: ' . $e->getMessage()); return; }
            $token = bin2hex(random_bytes(24));
            $this->resets->deleteForUser((int)$user['id']);
            $this->resets->create((int)$user['id'], $token, 3600);
            $resetUrl = rtrim(SITE_URL, '/') . '/?reset_token=' . rawurlencode($token);
            $sent = sendEmail(
                $user['email'],
                'Reset your IQP Farms password',
                "Hello {$user['name']},\n\nClick to reset your password:\n\n{$resetUrl}\n\nExpires in 1 hour.\n\n— IQP Farms Limited"
            );
            if (!$sent) \IqpBox\Security\OtpGuard::release($slot);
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

        $token = strtolower(trim((string)($input['token'] ?? '')));
        $reset = $this->resets->findValid($token);
        if (!$reset) {
            throw new \InvalidArgumentException('Reset link is invalid or expired.');
        }

        $hash = PasswordPolicy::hash((string)$input['password']);
        $this->users->updatePassword((int)$reset['user_id'], $hash);
        LoginVerifyService::forget((int)$reset['user_id']);   // a new password forgets every remembered device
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
        // Security audit (December 2026): each enquiry e-mails the office, so cap it per visitor (IP) and per sender.
        if (!LoginThrottle::attempt('contact', 5, 3600) || !\IqpBox\Security\RateLimiter::hit('contact_email', strtolower(trim((string)($input['email'] ?? $input['c_email'] ?? ''))), 3, 3600)) {
            throw new \RuntimeException('Too many messages from you in the last hour. Please try again later or call us.');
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
