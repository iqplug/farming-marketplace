<?php
use IqpBox\Security\Totp;
use IqpBox\Security\TwoFactor;
$b32 = function (string $raw): string { $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; foreach (str_split($raw) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT); $o = ''; foreach (str_split($bits, 5) as $ch) $o .= $a[bindec(str_pad($ch, 5, '0'))]; return $o; };
return [
    'RFC 6238 SHA-1 vector at T=59 gives 287082' => function () use ($b32) {
        t_equal(Totp::code($b32('12345678901234567890'), 59), '287082', 'code');
    },
    'RFC 6238 vector at T=1111111109 gives 081804' => function () use ($b32) {
        t_equal(Totp::code($b32('12345678901234567890'), 1111111109), '081804', 'code');
    },
    'verify accepts one step either side, not two' => function () {
        $s = Totp::secret(); $t = 1_700_000_000;
        t_assert(Totp::verify($s, Totp::code($s, $t - 30), $t), '-1 step');
        t_assert(Totp::verify($s, Totp::code($s, $t + 30), $t), '+1 step');
        t_assert(!Totp::verify($s, Totp::code($s, $t - 60), $t), '-2 steps');
        t_assert(!Totp::verify($s, '12345', $t), 'short code');
    },
    'secret is 32 base32 characters' => function () { t_assert((bool)preg_match('/^[A-Z2-7]{32}$/', Totp::secret()), 'format'); },
    'otpauth uri names IQP Farms' => function () {
        t_assert(str_starts_with(Totp::uri('ABC', 'a@b.c'), 'otpauth://totp/IQP%20Farms:a%40b.c?secret=ABC&issuer=IQP%20Farms'), 'uri');
    },
    'enrol, confirm, then a backup code works once' => function () {
        $f = t_db_reset_fixture(); $uid = $f['admin'];
        TwoFactor::reset($uid);
        $secret = TwoFactor::beginEnrol($uid);
        t_assert(!TwoFactor::isEnrolled($uid), 'not yet confirmed');
        $codes = TwoFactor::confirmEnrol($uid, Totp::code($secret));
        t_equal(count($codes), 10, 'backup codes');
        t_assert(TwoFactor::isEnrolled($uid), 'enrolled');
        t_assert(TwoFactor::verify($uid, Totp::code($secret)), 'app code');
        t_assert(TwoFactor::verify($uid, $codes[0]), 'backup first use');
        t_assert(!TwoFactor::verify($uid, $codes[0]), 'backup second use refused');
        TwoFactor::reset($uid);
    },
    'secret is stored encrypted' => function () {
        $f = t_db_reset_fixture(); $uid = $f['admin'];
        TwoFactor::reset($uid); $secret = TwoFactor::beginEnrol($uid);
        $row = \DB::fetch('SELECT secret_enc FROM user_2fa WHERE user_id=?', [$uid]);
        t_assert(!str_contains((string)$row['secret_enc'], $secret), 'not plain');
        TwoFactor::reset($uid);
    },
    'email code works once and expires after 10 minutes' => function () {
        $f = t_db_reset_fixture(); $uid = $f['admin'];
        TwoFactor::reset($uid); $s = TwoFactor::beginEnrol($uid); TwoFactor::confirmEnrol($uid, Totp::code($s));
        $code = TwoFactor::issueEmailCode($uid, 1_800_000_000);
        t_assert(!TwoFactor::verify($uid, $code, 1_800_000_000 + 601), 'expired');
        $code = TwoFactor::issueEmailCode($uid, 1_800_000_000);
        t_assert(TwoFactor::verify($uid, $code, 1_800_000_100), 'valid');
        t_assert(!TwoFactor::verify($uid, $code, 1_800_000_120), 'single use');
        TwoFactor::reset($uid);
    },
];
