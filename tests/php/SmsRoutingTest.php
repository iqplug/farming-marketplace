<?php
// v14.6: texts go through a provider chosen by the number's country code (SMS_PROVIDER_<code>), with SMS_PROVIDER for
// everyone else, and one retry through the other configured provider when the first refuses.
// Two local stand-ins (tests/php/fixtures/sms_mock.php) play Termii and Twilio.
$dir = sys_get_temp_dir();
$two = function (callable $fn, int $termiiStatus = 200, int $twilioStatus = 201, array $extraEnv = []) use ($dir) {
    $servers = ['termii' => [8197, $termiiStatus], 'twilio' => [8198, $twilioStatus]];
    $pids = [];
    foreach ($servers as $name => [$port, $status]) {
        $file = "$dir/smsroute_{$name}_" . getmypid() . '.json';
        @unlink($file); file_put_contents("$file.status", (string)$status);
        $pids[] = (int)shell_exec(sprintf('SMS_MOCK_FILE=%s php -S 127.0.0.1:%d %s > /dev/null 2>&1 & echo $!', escapeshellarg($file), $port, escapeshellarg(__DIR__ . '/fixtures/sms_mock.php')));
    }
    usleep(450000);
    $env = ['SMS_PROVIDER' => 'twilio', 'SMS_PROVIDER_234' => 'termii', 'SMS_FALLBACK' => '',
            'TWILIO_SID' => 'ACtest', 'TWILIO_TOKEN' => 'tok', 'TWILIO_FROM' => '+18885550100', 'TWILIO_API_BASE' => 'http://127.0.0.1:8198',
            'TERMII_API_KEY' => 'TLtest', 'TERMII_FROM' => 'IQPFarms', 'TERMII_CHANNEL' => '', 'TERMII_BASE_URL' => 'http://127.0.0.1:8197'] + [];
    $env = array_merge($env, $extraEnv);
    $old = []; foreach ($env as $k => $v) { $old[$k] = getenv($k); putenv($v === '' ? $k : "$k=$v"); }
    try { $fn(); } finally {
        foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v");
        foreach ($pids as $p) if ($p) posix_kill($p, SIGTERM);
        foreach (['termii', 'twilio'] as $n) { @unlink("$dir/smsroute_{$n}_" . getmypid() . '.json'); @unlink("$dir/smsroute_{$n}_" . getmypid() . '.json.status'); }
    }
};
$hit = fn(string $name) => json_decode((string)@file_get_contents("$dir/smsroute_{$name}_" . getmypid() . '.json'), true) ?: [];
$logOf = fn(string $mark) => \DB::fetchAll('SELECT provider, status FROM sms_log WHERE body LIKE ? ORDER BY id', ['%' . $mark . '%']);
$clean = fn(string $mark) => \DB::run('DELETE FROM sms_log WHERE body LIKE ?', ['%' . $mark . '%']);
return [
    'the provider is chosen by country code, longest code first, SMS_PROVIDER for the rest' => function () use ($two) {
        $two(function () {
            t_equal(smsProviderFor('+2348031234567'), 'termii', 'Nigeria → SMS_PROVIDER_234');
            t_equal(smsProviderFor('+254712345678'), 'twilio', 'Kenya → default');
            t_equal(smsProviderFor('+15145550100'), 'twilio', 'Canada → default');
            putenv('SMS_PROVIDER_1=vonage'); putenv('SMS_PROVIDER_1514=africastalking');
            t_equal(smsProviderFor('+15145550100'), 'africastalking', 'longest matching code wins');
            t_equal(smsProviderFor('+12125550100'), 'vonage', 'shorter code when the longer does not match');
            putenv('SMS_PROVIDER_1'); putenv('SMS_PROVIDER_1514');
        });
    },
    'a Nigerian code goes to Termii on the DND route, without the plus' => function () use ($two, $hit, $logOf, $clean) {
        $two(function () use ($hit, $logOf, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            t_assert(sendSms('0803 123 4567', "Code $mark") === true, 'sent');
            $r = $hit('termii'); $b = json_decode($r['body'] ?? '{}', true) ?: [];
            t_equal($r['uri'] ?? '', '/api/sms/send', 'Termii endpoint');
            t_equal([$b['to'] ?? '', $b['from'] ?? '', $b['channel'] ?? '', $b['api_key'] ?? ''], ['2348031234567', 'IQPFarms', 'dnd', 'TLtest'], 'Termii fields; dnd when TERMII_CHANNEL is empty');
            t_equal($hit('twilio'), [], 'Twilio not called');
            t_equal(array_map(fn($x) => $x['provider'] . ':' . $x['status'], $logOf($mark)), ['termii:sent'], 'one log line');
            $clean($mark);
        });
    },
    'TERMII_CHANNEL still overrides the route' => function () use ($two, $hit, $clean) {
        $two(function () use ($hit, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            sendSms('08031234567', "Code $mark");
            t_equal((json_decode($hit('termii')['body'] ?? '{}', true) ?: [])['channel'] ?? '', 'generic', 'channel from .env');
            $clean($mark);
        }, 200, 201, ['TERMII_CHANNEL' => 'generic']);
    },
    'other countries go to the default provider' => function () use ($two, $hit, $logOf, $clean) {
        $two(function () use ($hit, $logOf, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            t_assert(sendSms('+254712345678', "Code $mark") === true, 'sent');
            parse_str($hit('twilio')['body'] ?? '', $b);
            t_equal([$b['To'] ?? '', $b['From'] ?? ''], ['+254712345678', '+18885550100'], 'Twilio got the Kenyan number');
            t_equal($hit('termii'), [], 'Termii not called');
            t_equal(array_map(fn($x) => $x['provider'] . ':' . $x['status'], $logOf($mark)), ['twilio:sent'], 'one log line');
            $clean($mark);
        });
    },
    'when the first provider refuses, the other configured one is tried once' => function () use ($two, $hit, $logOf, $clean) {
        $two(function () use ($hit, $logOf, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            t_assert(sendSms('08031234567', "Code $mark") === true, 'delivered by the second provider');
            parse_str($hit('twilio')['body'] ?? '', $b);
            t_equal($b['To'] ?? '', '+2348031234567', 'Twilio got the Nigerian number');
            t_equal(array_map(fn($x) => $x['provider'] . ':' . $x['status'], $logOf($mark)), ['termii:failed', 'twilio:sent'], 'both attempts logged');
            $clean($mark);
        }, 500, 201);
    },
    'both refuse: false, two attempts, no third' => function () use ($two, $logOf, $clean) {
        $two(function () use ($logOf, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            t_assert(sendSms('+254712345678', "Code $mark") === false, 'not sent');
            t_equal(array_map(fn($x) => $x['provider'] . ':' . $x['status'], $logOf($mark)), ['twilio:failed', 'termii:failed'], 'two attempts');
            $clean($mark);
        }, 500, 401);
    },
    'SMS_FALLBACK=0 turns the retry off' => function () use ($two, $hit, $logOf, $clean) {
        $two(function () use ($hit, $logOf, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            t_assert(sendSms('08031234567', "Code $mark") === false, 'not sent');
            t_equal($hit('twilio'), [], 'no retry');
            t_equal(count($logOf($mark)), 1, 'one attempt');
            $clean($mark);
        }, 500, 201, ['SMS_FALLBACK' => '0']);
    },
    'an unconfigured second provider is not tried, and a bad number is never retried' => function () use ($two, $logOf, $clean) {
        $two(function () use ($logOf, $clean) {
            $mark = 'T-RT-' . mt_rand(1000, 9999);
            t_assert(sendSms('08031234567', "Code $mark") === false, 'not sent');
            t_equal(count($logOf($mark)), 1, 'Twilio has no SID, so only Termii was tried');
            t_assert(sendSms('123', "Code $mark") === false, 'bad number');
            t_equal(count($logOf($mark)), 2, 'bad number logged once, not retried');
            $clean($mark);
        }, 500, 201, ['TWILIO_SID' => '']);
    },
    'texts are ready when the provider for that number is set up' => function () use ($two) {
        $two(function () {
            t_assert(\IqpBox\Services\PhoneCodeService::smsReady(), 'ready overall');
            t_assert(\IqpBox\Services\PhoneCodeService::smsReady('+2348031234567'), 'Nigeria ready (Termii)');
            t_assert(\IqpBox\Services\PhoneCodeService::smsReady('+254712345678'), 'Kenya ready through the retry provider (Termii)');
        }, 200, 201, ['TWILIO_SID' => '']);
        $two(function () {
            t_assert(!\IqpBox\Services\PhoneCodeService::smsReady('+254712345678'), 'Kenya not ready: Twilio has no SID and the retry is off');
            t_assert(\IqpBox\Services\PhoneCodeService::smsReady('+2348031234567'), 'Nigeria still ready (Termii)');
        }, 200, 201, ['TWILIO_SID' => '', 'SMS_FALLBACK' => '0']);
        $two(function () {
            t_assert(\IqpBox\Services\PhoneCodeService::smsReady('+2348031234567'), 'Nigeria ready through the retry provider when Termii keys are missing');
            t_equal(smsProvidersReady(), ['twilio'], 'only Twilio has its settings');
        }, 200, 201, ['TERMII_API_KEY' => '']);
    },
];
