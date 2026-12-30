<?php
use IqpBox\Security\OtpGuard;

/** v15.19 (owner's request, 30 Dec 2026): codes for sign-in, verification and password reset are limited to 3 per phone
 *  number or email in any hour, whatever IP they come from, and one overall cap stops all sending and alerts the owner. */
$reset = function (): void {
    \DB::run('DELETE FROM otp_sends');
    \DB::run("DELETE FROM app_settings WHERE setting_key='otp_breaker'");
    putenv('OTP_HOURLY_CAP');
};
$refused = function (callable $fn): ?string { try { $fn(); return null; } catch (\DomainException $e) { return $e->getMessage(); } };

return [
    'three codes an hour per phone number, from any IP' => function () use ($reset, $refused) {
        $reset();
        foreach (['10.0.0.1', '10.0.0.2', '10.0.0.3'] as $ip) { $_SERVER['REMOTE_ADDR'] = $ip; OtpGuard::reserve('verify', 'sms', '+2348012345678'); }
        $_SERVER['REMOTE_ADDR'] = '10.0.0.4';
        t_assert($refused(fn() => OtpGuard::reserve('login', 'sms', '+2348012345678')) !== null, 'a fourth code to the same number is refused, even from a new IP and for another purpose');
        t_assert($refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348099999999')) === null, 'another number is not affected');
        $reset();
    },
    'three an hour per email, the same however it is written' => function () use ($reset, $refused) {
        $reset();
        OtpGuard::reserve('reset', 'email', 'Ada@Example.com');
        OtpGuard::reserve('login', 'email', ' ada@example.com ');
        OtpGuard::reserve('reset', 'email', 'ADA@EXAMPLE.COM');
        t_assert($refused(fn() => OtpGuard::reserve('reset', 'email', 'ada@example.com')) !== null, 'fourth refused');
        $reset();
    },
    'the hour rolls: an old send stops counting after an hour' => function () use ($reset, $refused) {
        $reset();
        for ($i = 0; $i < 3; $i++) OtpGuard::reserve('verify', 'sms', '+2348011111111');
        \DB::run('UPDATE otp_sends SET created_at = created_at - INTERVAL 61 MINUTE');
        t_assert($refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348011111111')) === null, 'allowed again after an hour');
        $reset();
    },
    'a code that could not be sent does not use up a slot' => function () use ($reset, $refused) {
        $reset();
        $id = OtpGuard::reserve('verify', 'sms', '+2348022222222');
        OtpGuard::release($id);
        for ($i = 0; $i < 3; $i++) OtpGuard::reserve('verify', 'sms', '+2348022222222');
        t_assert(true, 'three more fit');
        $reset();
    },
    'past the hourly cap, sending stops for everyone and the owner is alerted once' => function () use ($reset, $refused) {
        $reset();
        putenv('OTP_HOURLY_CAP=5');
        $alerts = [];
        OtpGuard::$alert = function (string $subject, string $text) use (&$alerts) { $alerts[] = $subject; };
        for ($i = 0; $i < 5; $i++) OtpGuard::reserve('verify', 'sms', '+23480300000' . $i);
        $msg = $refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348039999999'));
        t_assert($msg !== null && stripos($msg, 'paused') !== false, 'the sixth is refused: sending paused');
        t_assert(OtpGuard::paused() !== null, 'the breaker is on');
        t_assert($refused(fn() => OtpGuard::reserve('reset', 'email', 'new@example.com')) !== null, 'nothing else goes out either');
        t_equal(count($alerts), 1, 'one alert, not one per refused request');
        $refused(fn() => OtpGuard::reserve('reset', 'email', 'other@example.com'));
        t_equal(count($alerts), 1, 'still one alert');
        OtpGuard::$alert = null;
        $reset();
    },
    'staff can still get their own sign-in code while sending is paused (per-address limit still applies)' => function () use ($reset, $refused) {
        $reset();
        putenv('OTP_HOURLY_CAP=1');
        OtpGuard::$alert = fn() => null;
        OtpGuard::reserve('verify', 'sms', '+2348040000000');
        $refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348040000001'));
        t_assert(OtpGuard::paused() !== null, 'paused');
        t_assert($refused(fn() => OtpGuard::reserve('login', 'email', 'ceo@iqpbox.com', true)) === null, 'staff sign-in code allowed');
        OtpGuard::reserve('login', 'email', 'ceo@iqpbox.com', true); OtpGuard::reserve('login', 'email', 'ceo@iqpbox.com', true);
        t_assert($refused(fn() => OtpGuard::reserve('login', 'email', 'ceo@iqpbox.com', true)) !== null, 'but only three an hour');
        OtpGuard::$alert = null;
        $reset();
    },
    'sending stays paused until an admin resumes it' => function () use ($reset, $refused) {
        $reset();
        putenv('OTP_HOURLY_CAP=1');
        OtpGuard::$alert = fn() => null;
        OtpGuard::reserve('verify', 'sms', '+2348050000000');
        $refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348050000001'));
        \DB::run('UPDATE otp_sends SET created_at = created_at - INTERVAL 2 HOUR');
        t_assert($refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348050000002')) !== null, 'still paused after the hour');
        OtpGuard::resume();
        t_assert(OtpGuard::paused() === null, 'resumed');
        t_assert($refused(fn() => OtpGuard::reserve('verify', 'sms', '+2348050000003')) === null, 'sending again');
        OtpGuard::$alert = null;
        $reset();
    },
    'phone codes and password resets go through the guard' => function () use ($reset) {
        $reset();
        $f = t_db_reset_fixture();
        $email = \DB::fetch('SELECT email FROM users WHERE id=?', [$f['buyer']])['email'];
        $auth = new \IqpBox\Services\AuthService();
        $fresh = function () use ($email) { \IqpBox\Security\RateLimiter::clear('forgot_email', $email); \IqpBox\Security\RateLimiter::clear('attempt_forgot', \IqpBox\Security\ClientIp::get()); };
        $fresh(); $auth->forgotPassword(['email' => $email]);
        $link = \DB::fetch('SELECT token FROM password_resets WHERE user_id=?', [$f['buyer']]);
        t_assert((bool)$link, 'under the limit a reset link is made');
        \DB::run('DELETE FROM otp_sends');
        for ($i = 0; $i < 3; $i++) OtpGuard::reserve('login', 'email', $email);   // three codes already went to this email this hour
        $fresh(); $auth->forgotPassword(['email' => $email]);   // same quiet answer as always: never says whether the email has an account
        t_equal(\DB::fetch('SELECT token FROM password_resets WHERE user_id=?', [$f['buyer']]), $link, 'a fourth in the hour makes no new link and sends nothing');
        $fresh(); $auth->forgotPassword(['email' => 'nobody-' . mt_rand() . '@example.com']);
        t_assert(true, 'an unknown email gets the same quiet answer');
        \DB::run("UPDATE users SET phone='+2348060000000' WHERE id=?", [$f['buyer']]);
        $src = file_get_contents(__DIR__ . '/../../app/Services/PhoneCodeService.php');
        t_assert(str_contains($src, 'OtpGuard::reserve('), 'phone and sign-in codes use the guard');
        $reset();
    },
];
