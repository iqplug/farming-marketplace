<?php
// v15.13 Face ID / fingerprint sign-in (PasskeyService) and Google/Facebook/Apple/TikTok sign-in (SocialLoginService).
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\PasskeyService as PK;
use IqpBox\Services\SocialLoginService as SO;
use IqpBox\Security\Cbor;

if (!function_exists('pk_cbor')) {
    // a tiny CBOR writer for the test (maps with int/text keys, byte strings, ints)
    function pk_cbor($v): string {
        $head = function (int $major, int $n): string {
            if ($n < 24) return chr(($major << 5) | $n);
            if ($n < 256) return chr(($major << 5) | 24) . chr($n);
            return chr(($major << 5) | 25) . pack('n', $n);
        };
        if (is_int($v)) return $v >= 0 ? $head(0, $v) : $head(1, -1 - $v);
        if (is_array($v)) { $o = $head(5, count($v)); foreach ($v as $k => $x) $o .= pk_cbor(is_int($k) ? $k : (string)$k) . pk_cbor($x); return $o; }
        if ($v instanceof \stdClass) return $head(3, strlen($v->t)) . $v->t;
        return $head(2, strlen($v)) . $v;
    }
    function pk_text(string $s): \stdClass { $o = new \stdClass; $o->t = $s; return $o; }
    /** A pretend phone: makes an EC P-256 key and answers like a passkey would. */
    function pk_device(): array {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($key)['ec'];
        return ['key' => $key, 'x' => str_pad($d['x'], 32, "\0", STR_PAD_LEFT), 'y' => str_pad($d['y'], 32, "\0", STR_PAD_LEFT), 'id' => random_bytes(16)];
    }
    function pk_client(string $type, string $challenge, string $origin = 'https://iqpbox.com'): string {
        return PK::b64u(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin, 'crossOrigin' => false]));
    }
}

return [
    'a passkey is added, then signs the person in; wrong site, old challenge or copied key are refused' => function () {
        $_SERVER['HTTP_HOST'] = 'iqpbox.com'; $_SESSION = $_SESSION ?? [];
        $f = t_db_reset_fixture();
        $u = \DB::fetch('SELECT * FROM users WHERE id=?', [$f['buyer']]);
        \DB::run('DELETE FROM passkeys WHERE user_id=?', [$u['id']]); \DB::run('DELETE FROM rate_limits');
        $dev = pk_device();
        $o = PK::registerOptions($u);
        t_equal($o['rp']['id'], 'iqpbox.com', 'the passkey belongs to iqpbox.com (and rider.iqpbox.com)');
        $cose = pk_cbor([1 => 2, 3 => -7, -1 => 1, -2 => $dev['x'], -3 => $dev['y']]);
        $ad = hash('sha256', 'iqpbox.com', true) . chr(0x45) . pack('N', 0) . str_repeat("\0", 16) . pack('n', 16) . $dev['id'] . $cose;
        $att = pk_cbor(['fmt' => pk_text('none'), 'attStmt' => [], 'authData' => $ad]);
        $list = PK::register($u, ['id' => PK::b64u($dev['id']), 'clientDataJSON' => pk_client('webauthn.create', $o['challenge']), 'attestationObject' => PK::b64u($att), 'name' => 'Test phone']);
        t_equal(count($list), 1, 'one passkey saved');
        v13_throws(fn() => PK::register($u, ['id' => PK::b64u($dev['id']), 'clientDataJSON' => pk_client('webauthn.create', $o['challenge']), 'attestationObject' => PK::b64u($att)]), 'too long');

        $answer = function (int $count, string $origin = 'https://iqpbox.com', ?string $challenge = null, int $flags = 0x05) use ($dev) {
            $lo = PK::loginOptions();
            $cd = pk_client('webauthn.get', $challenge ?? $lo['challenge'], $origin);
            $ad = hash('sha256', 'iqpbox.com', true) . chr($flags) . pack('N', $count);
            openssl_sign($ad . hash('sha256', PK::unb64u($cd), true), $sig, $dev['key'], OPENSSL_ALGO_SHA256);
            return ['id' => PK::b64u($dev['id']), 'clientDataJSON' => $cd, 'authenticatorData' => PK::b64u($ad), 'signature' => PK::b64u($sig), 'userHandle' => PK::b64u(PK::userHandle((int)\DB::fetch('SELECT user_id FROM passkeys WHERE credential_id=?', [PK::b64u($dev['id'])])['user_id']))];
        };
        t_equal((int)PK::login($answer(5))['id'], (int)$u['id'], 'signed in as the buyer');
        v13_throws(fn() => PK::login($answer(6, 'https://evil.example')), 'another website');
        v13_throws(fn() => PK::login($answer(7, 'https://iqpbox.com', PK::b64u(random_bytes(32)))), 'old');
        v13_throws(fn() => PK::login($answer(8, 'https://iqpbox.com', null, 0x01)), 'not checked');      // no face/finger check
        v13_throws(fn() => PK::login($answer(3)), 'copied');                                              // counter went back
        $bad = $answer(9); $bad['signature'] = PK::b64u(random_bytes(70));
        v13_throws(fn() => PK::login($bad), 'check failed');
        t_assert(PK::originAllowed('https://rider.iqpbox.com', 'iqpbox.com') && !PK::originAllowed('https://iqpbox.com.evil.io', 'iqpbox.com') && !PK::originAllowed('http://iqpbox.com', 'iqpbox.com'), 'origin rules');
        $admin = \DB::fetch("SELECT * FROM users WHERE role IN ('admin','superadmin') LIMIT 1");
        if ($admin) v13_throws(fn() => PK::registerOptions($admin), 'Admin accounts');
        \DB::run('DELETE FROM passkeys WHERE user_id=?', [$u['id']]);
    },
    'Google, Facebook, Apple and TikTok: right account, no takeover by email, state must match' => function () {
        $_SERVER['HTTP_HOST'] = 'iqpbox.com'; $_SESSION = $_SESSION ?? [];
        $f = t_db_reset_fixture();
        foreach (['GOOGLE_CLIENT_ID=g', 'GOOGLE_CLIENT_SECRET=s', 'FACEBOOK_APP_ID=f', 'FACEBOOK_APP_SECRET=s', 'TIKTOK_CLIENT_KEY=t', 'TIKTOK_CLIENT_SECRET=s'] as $e) putenv($e);
        try {
            t_equal(array_column(SO::providers(), 'id'), ['google', 'facebook', 'tiktok'], 'only providers with keys are shown');
            $who = [];
            SO::$http = function ($m, $url, $h, $form) use (&$who) {
                if (str_contains($url, 'googleapis.com/v1/userinfo')) return [200, $who];
                if (str_contains($url, 'graph.facebook.com/me')) return [200, $who];
                if (str_contains($url, 'tiktokapis.com/v2/user/info')) return [200, ['data' => ['user' => $who]]];
                if (str_contains($url, 'token')) return [200, ['access_token' => 'AT']];
                return [500, null];
            };
            $go = function (string $p, array $person, ?int $link = null) use (&$who) {
                $who = $person; $url = SO::start($p, $link, '/cart');
                parse_str(parse_url($url, PHP_URL_QUERY), $q);
                return SO::finish($p, ['code' => 'C', 'state' => $q['state']]);
            };
            $buyer = \DB::fetch('SELECT * FROM users WHERE id=?', [$f['buyer']]);
            \DB::run("DELETE FROM social_logins"); \DB::run("DELETE FROM users WHERE email='new.google@test.local'");
            // Google with the buyer's confirmed email → the buyer's account, now connected
            $r = $go('google', ['sub' => 'g-1', 'email' => $buyer['email'], 'email_verified' => true, 'name' => 'X']);
            t_equal([(int)$r['user']['id'], $r['next']], [(int)$buyer['id'], '/cart'], 'Google joins the account with the same confirmed email');
            t_equal((int)$go('google', ['sub' => 'g-1', 'email' => 'changed@x.y', 'email_verified' => true])['user']['id'], (int)$buyer['id'], 'next time by the connection itself');
            // Facebook with the same email is NOT joined (Facebook does not confirm emails)
            v13_throws(fn() => $go('facebook', ['id' => 'fb-1', 'email' => $buyer['email'], 'name' => 'X']), 'already uses');
            // a new person by Google → a new buyer account
            $n = $go('google', ['sub' => 'g-2', 'email' => 'new.google@test.local', 'email_verified' => true, 'name' => 'New Person']);
            t_equal([$n['user']['role'], $n['user']['name'], \DB::fetch('SELECT terms_version FROM users WHERE id=?', [$n['user']['id']])['terms_version']], ['buyer', 'New Person', \IqpBox\Support\Legal::VERSION], 'new buyer with the terms accepted');
            // TikTok has no email: only connect from Account settings
            v13_throws(fn() => $go('tiktok', ['open_id' => 'tt-1', 'display_name' => 'T']), 'did not share an email');
            t_equal($go('tiktok', ['open_id' => 'tt-1', 'display_name' => 'T'], (int)$buyer['id'])['linked'], true, 'TikTok connected from Account settings');
            t_equal((int)$go('tiktok', ['open_id' => 'tt-1'])['user']['id'], (int)$buyer['id'], 'then TikTok signs the buyer in');
            v13_throws(fn() => $go('tiktok', ['open_id' => 'tt-1'], (int)$n['user']['id']), 'another IQP account');
            // a forged return (state from another session) is refused
            SO::start('google', null, '/');
            v13_throws(fn() => SO::finish('google', ['code' => 'C', 'state' => 'forged']), 'old');
            v13_throws(fn() => SO::finish('google', ['code' => 'C', 'state' => 'x']), 'old');   // and the one-time state is gone
        } finally {
            SO::$http = null;
            foreach (['GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET', 'FACEBOOK_APP_ID', 'FACEBOOK_APP_SECRET', 'TIKTOK_CLIENT_KEY', 'TIKTOK_CLIENT_SECRET'] as $e) putenv($e);
            \DB::run("DELETE FROM social_logins"); \DB::run("DELETE FROM users WHERE email='new.google@test.local'");
        }
    },
];
