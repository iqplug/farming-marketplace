<?php
// SMS (December 2026): Nigerian numbers in the international form providers need, the Twilio request shape,
// a short time limit, and every attempt in sms_log. Uses a local stand-in for Twilio (tests/php/fixtures/sms_mock.php).
$mockFile = sys_get_temp_dir() . '/sms_mock_' . getmypid() . '.json';
$withMock = function (callable $fn, int $status = 201) use ($mockFile) {
    @unlink($mockFile); file_put_contents($mockFile . '.status', (string)$status);
    $port = 8199;
    $cmd = sprintf('SMS_MOCK_FILE=%s php -S 127.0.0.1:%d %s > /dev/null 2>&1 & echo $!', escapeshellarg($mockFile), $port, escapeshellarg(__DIR__ . '/fixtures/sms_mock.php'));
    $pid = (int)shell_exec($cmd); usleep(400000);
    $env = ['SMS_PROVIDER' => 'twilio', 'TWILIO_SID' => 'ACtest', 'TWILIO_TOKEN' => 'tok', 'TWILIO_FROM' => 'IQPFarms', 'TWILIO_API_BASE' => "http://127.0.0.1:$port"];
    $old = []; foreach ($env as $k => $v) { $old[$k] = getenv($k); putenv("$k=$v"); }
    try { $fn(); } finally {
        foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
        if ($pid) posix_kill($pid, SIGTERM); @unlink($mockFile . '.status');
    }
};
$last = fn() => json_decode((string)@file_get_contents($mockFile), true) ?: [];
return [
    'Nigerian numbers become +234…; other forms are kept or refused' => function () {
        t_equal(smsNumber('0803 123 4567'), '+2348031234567', 'local 0803');
        t_equal(smsNumber('08031234567'), '+2348031234567', 'local, no spaces');
        t_equal(smsNumber('2348031234567'), '+2348031234567', '234 without plus');
        t_equal(smsNumber('+234 803-123-4567'), '+2348031234567', 'already international');
        t_equal(smsNumber('+447700900123'), '+447700900123', 'another country kept');
        t_equal(smsNumber('12345'), '', 'too short');
        t_equal(smsNumber(''), '', 'empty');
    },
    'Twilio gets the international number, sender and message, with basic auth' => function () use ($withMock, $last) {
        $withMock(function () use ($last) {
            $mark = 'T-SMS-' . mt_rand(1000, 9999);
            t_assert(sendSms('0803 123 4567', "Hello $mark") === true, 'reported as sent');
            $r = $last();
            t_equal($r['uri'] ?? '', '/2010-04-01/Accounts/ACtest/Messages.json', 'Twilio messages endpoint');
            t_equal([$r['auth_user'] ?? '', $r['auth_pw'] ?? ''], ['ACtest', 'tok'], 'account SID and token as basic auth');
            parse_str($r['body'] ?? '', $b);
            t_equal([$b['To'] ?? '', $b['From'] ?? '', $b['Body'] ?? ''], ['+2348031234567', 'IQPFarms', "Hello $mark"], 'form fields');
            $log = \DB::fetch('SELECT to_phone, provider, status FROM sms_log WHERE body LIKE ? ORDER BY id DESC LIMIT 1', ['%' . $mark . '%']);
            t_equal([$log['to_phone'] ?? '', $log['provider'] ?? '', $log['status'] ?? ''], ['+2348031234567', 'twilio', 'sent'], 'logged as sent');
            \DB::run('DELETE FROM sms_log WHERE body LIKE ?', ['%' . $mark . '%']);
        });
    },
    'a refused send returns false and is logged with the reason' => function () use ($withMock) {
        $withMock(function () {
            $mark = 'T-SMS-' . mt_rand(1000, 9999);
            t_assert(sendSms('08031234567', "Hello $mark") === false, 'reported as failed');
            $log = \DB::fetch('SELECT status, error FROM sms_log WHERE body LIKE ? ORDER BY id DESC LIMIT 1', ['%' . $mark . '%']);
            t_equal($log['status'] ?? '', 'failed', 'logged as failed');
            t_assert(str_contains((string)($log['error'] ?? ''), '401'), 'error names the HTTP status: ' . ($log['error'] ?? ''));
            \DB::run('DELETE FROM sms_log WHERE body LIKE ?', ['%' . $mark . '%']);
        }, 401);
    },
    'a bad number or missing settings fail without calling anyone, and are logged' => function () {
        $old = getenv('TWILIO_SID'); putenv('SMS_PROVIDER=twilio'); putenv('TWILIO_SID');
        $mark = 'T-SMS-' . mt_rand(1000, 9999);
        t_assert(sendSms('08031234567', "Hello $mark") === false, 'no SID: not sent');
        $log = \DB::fetch('SELECT status, error FROM sms_log WHERE body LIKE ? ORDER BY id DESC LIMIT 1', ['%' . $mark . '%']);
        t_equal($log['status'] ?? '', 'failed', 'logged');
        t_assert(str_contains((string)$log['error'], 'TWILIO_SID'), 'says what is missing: ' . $log['error']);
        t_assert(sendSms('123', "Hello $mark") === false, 'bad number refused');
        \DB::run('DELETE FROM sms_log WHERE body LIKE ?', ['%' . $mark . '%']);
        if ($old !== false) putenv("TWILIO_SID=$old"); else putenv('SMS_PROVIDER');
    },
    'a seller is texted when their part of an order is paid' => function () use ($withMock, $last) {
        $f = t_db_reset_fixture();
        $old = \DB::fetch('SELECT phone FROM users WHERE id=?', [$f['sellerA']])['phone'];
        \DB::run('UPDATE users SET phone=? WHERE id=?', ['0803 555 0101', $f['sellerA']]);
        $withMock(function () use ($f, $last) {
            \IqpBox\Services\PaymentVerifyService::textSellerPaid('IQP-TSMS1', $f['sellerA'], 1250.5);
            parse_str($last()['body'] ?? '', $b);
            t_equal($b['To'] ?? '', '+2348035550101', 'the seller\'s number');
            t_assert(str_contains($b['Body'] ?? '', 'IQP-TSMS1') && str_contains($b['Body'] ?? '', '1,250.50'), 'order and share in the text: ' . ($b['Body'] ?? ''));
            t_assert(mb_strlen($b['Body'] ?? '') <= 160, 'fits one SMS');
        });
        \DB::run('UPDATE users SET phone=? WHERE id=?', [$old, $f['sellerA']]);
        \DB::run("DELETE FROM sms_log WHERE body LIKE '%IQP-TSMS1%'");
    },
    'a seller without a phone number is skipped quietly' => function () {
        $f = t_db_reset_fixture();
        $old = \DB::fetch('SELECT phone FROM users WHERE id=?', [$f['sellerB']])['phone'];
        \DB::run('UPDATE users SET phone=NULL WHERE id=?', [$f['sellerB']]);
        \IqpBox\Services\PaymentVerifyService::textSellerPaid('IQP-TSMS2', $f['sellerB'], 100);
        t_equal((int)(\DB::fetch("SELECT COUNT(*) n FROM sms_log WHERE body LIKE '%IQP-TSMS2%'")['n'] ?? 0), 0, 'nothing sent or logged');
        \DB::run('UPDATE users SET phone=? WHERE id=?', [$old, $f['sellerB']]);
    },
];
