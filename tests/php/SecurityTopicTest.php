<?php
// v15.22 (owner's request, 30 Dec 2026): IQP HQ's Cyber Watch floor shows real security signals. The partner API's
// business topic "security" gives counts only: codes sent in the last hour against the cap and whether sending is
// paused, failed sign-ins in the last day, and which health checks are failing. Never emails, phones or addresses.
use IqpBox\Services\PartnerApiService as PA;
use IqpBox\Security\OtpGuard;
use IqpBox\Security\LoginThrottle;

return [
    'security counts codes, failed sign-ins and failing health checks' => function () {
        \DB::run('DELETE FROM otp_sends'); \DB::run("DELETE FROM app_settings WHERE setting_key='otp_breaker'");
        \DB::run("DELETE FROM rate_limits WHERE bucket IN ('login_fail_email','login_fail_ip')");
        OtpGuard::reserve('login', 'sms', '+2348030000001'); OtpGuard::reserve('reset', 'email', 'a@example.com');
        LoginThrottle::recordFailure('somebody@example.com'); LoginThrottle::recordFailure('somebody@example.com'); LoginThrottle::recordFailure('other@example.com');
        \DB::run("REPLACE INTO health_checks (check_key, status, detail, updated_at) VALUES ('test_disk','fail','Disk 97% full', NOW())");
        try {
            $s = PA::business('security');
            t_equal($s['codes']['last_hour'], 2, 'codes this hour');
            t_equal($s['codes']['cap'], OtpGuard::hourlyCap(), 'the cap');
            t_equal($s['codes']['paused'], false, 'sending normally');
            t_equal($s['sign_ins']['failed_24h'], 3, 'failed sign-ins');
            t_equal($s['sign_ins']['accounts_tried'], 2, 'two accounts');
            t_assert(in_array('test_disk', $s['health']['failing'], true), 'failing check named');
            t_assert($s['health']['fail'] >= 1, 'fail count');
            $flat = json_encode($s);
            foreach (['somebody@', 'other@', '+234803', 'a@example'] as $bad) t_assert(!str_contains($flat, $bad), 'no ' . $bad);
        } finally { \DB::run("DELETE FROM health_checks WHERE check_key='test_disk'"); \DB::run('DELETE FROM otp_sends'); }
    },
    'a paused breaker shows as paused, with when' => function () {
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('otp_breaker', ?)", [json_encode(['since' => '2026-12-30 10:00:00', 'count' => 900, 'cap' => 300])]);
        try { $s = PA::business('security'); t_equal([$s['codes']['paused'], $s['codes']['paused_since']], [true, '2026-12-30 10:00:00'], 'paused'); }
        finally { \DB::run("DELETE FROM app_settings WHERE setting_key='otp_breaker'"); }
    },
];
