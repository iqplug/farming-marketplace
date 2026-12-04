<?php
use IqpBox\Security\RateLimiter;
use IqpBox\Security\LoginThrottle;
$k = fn() => 'k' . bin2hex(random_bytes(4));
return [
    '5 hits allowed, 6th refused' => function () use ($k) {
        $key = $k(); $now = 1_000_000;
        for ($i = 1; $i <= 5; $i++) t_assert(RateLimiter::hit('t', $key, 5, 60, $now), "hit $i allowed");
        t_assert(!RateLimiter::hit('t', $key, 5, 60, $now + 10), '6th refused');
    },
    'a new window allows again' => function () use ($k) {
        $key = $k(); $now = 2_000_040;
        for ($i = 0; $i < 6; $i++) RateLimiter::hit('t', $key, 5, 60, $now);
        t_assert(RateLimiter::hit('t', $key, 5, 60, $now + 60), 'next window allowed');
    },
    'different keys are independent' => function () use ($k) {
        $a = $k(); $b = $k(); $now = 3_000_000;
        for ($i = 0; $i < 6; $i++) RateLimiter::hit('t', $a, 5, 60, $now);
        t_assert(RateLimiter::hit('t', $b, 5, 60, $now), 'other key allowed');
    },
    'retryAfter reports seconds to the window end' => function () use ($k) {
        t_equal(RateLimiter::retryAfter('t', $k(), 900, 900 * 1000 + 300), 600, 'retry');
    },
    'clear resets a key' => function () use ($k) {
        $key = $k(); $now = time();
        for ($i = 0; $i < 6; $i++) RateLimiter::hit('t', $key, 5, 60, $now);
        RateLimiter::clear('t', $key);
        t_assert(RateLimiter::hit('t', $key, 5, 60, $now), 'allowed after clear');
    },
    'login locks after 5 failures for one email, whatever the session' => function () {
        $email = 'lock' . bin2hex(random_bytes(3)) . '@test.local';
        // all command-line tests share one IP; earlier runs in the same 15 minutes must not trip the per-IP limit
        RateLimiter::clear('login_fail_ip', \IqpBox\Security\ClientIp::get());
        for ($i = 0; $i < 5; $i++) { $_SESSION = []; LoginThrottle::recordFailure($email); }
        $_SESSION = [];
        t_assert(LoginThrottle::isLocked($email), 'locked');
        LoginThrottle::clearFailures($email);
        t_assert(!LoginThrottle::isLocked($email), 'cleared');
    },
];
