<?php
// v15.1 Web Push: the message is decrypted here the way a browser would (RFC 8291, written separately from the sender),
// the VAPID signature is checked with the public key, and dead subscriptions are removed.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\PushService as P;

if (!function_exists('push_browser')) {
    /** A pretend browser: its key pair and auth secret, and the subscription it would give the site. */
    function push_browser(): array {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $d = openssl_pkey_get_details($k)['ec'];
        $pub = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
        $auth = random_bytes(16);
        return ['key' => $k, 'pub' => $pub, 'auth' => $auth,
            'sub' => ['endpoint' => 'https://fcm.googleapis.com/fcm/send/test-' . bin2hex(random_bytes(6)), 'keys' => ['p256dh' => P::b64u($pub), 'auth' => P::b64u($auth)]]];
    }
    /** RFC 8291 decryption, as the browser does it. */
    function push_decrypt(array $b, string $body): string {
        $salt = substr($body, 0, 16); $rs = unpack('N', substr($body, 16, 4))[1]; $idlen = ord($body[20]);
        $as = substr($body, 21, $idlen); $ct = substr($body, 21 + $idlen);
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $as;
        $asKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n");
        $shared = openssl_pkey_derive($asKey, $b['key'], 32);
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $b['pub'] . $as, $b['auth']);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $plain = openssl_decrypt(substr($ct, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($ct, -16));
        if ($plain === false || $rs !== 4096) return '';
        return substr($plain, 0, strrpos($plain, "\x02"));
    }
}

return [
    'a browser can decrypt the message' => function () {
        $b = push_browser();
        [$body, $headers] = P::encrypt('{"title":"Ọjà ti dé ✓"}', $b['pub'], $b['auth']);
        t_equal(push_decrypt($b, $body), '{"title":"Ọjà ti dé ✓"}', 'round trip');
        t_assert(in_array('Content-Encoding: aes128gcm', $headers, true), 'aes128gcm header');
    },
    'the VAPID token is signed with the key the browser was given' => function () {
        $h = P::vapidHeader('https://fcm.googleapis.com');
        t_assert(preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(\S+)$/', $h, $m) === 1, 'header shape');
        $claims = json_decode(P::unb64u($m[2]), true);
        t_equal($claims['aud'], 'https://fcm.googleapis.com', 'audience');
        t_assert($claims['exp'] > time() && $claims['exp'] <= time() + 86400, 'expires within a day');
        $raw = P::unb64u($m[3]); t_equal(strlen($raw), 64, 'r||s');
        $int = fn($x) => (ord(ltrim($x, "\0")[0] ?? "\0") & 0x80 ? "\0" : '') . (ltrim($x, "\0") ?: "\0");
        $r = $int(substr($raw, 0, 32)); $s = $int(substr($raw, 32));
        $seq = "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s)) . $s; $der = "\x30" . chr(strlen($seq)) . $seq;
        $pubDer = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . P::unb64u($m[4]);
        $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($pubDer), 64, "\n") . "-----END PUBLIC KEY-----\n";
        t_equal(openssl_verify($m[1] . '.' . $m[2], $der, $pem, OPENSSL_ALGO_SHA256), 1, 'signature verifies');
        t_equal($m[4], P::keys()['public'], 'same public key as /api/push.php gives browsers');
    },
    'subscriptions must be real push addresses with real keys' => function () {
        $f = t_db_reset_fixture(); $uid = (int)$f['buyer'];
        v13_throws(fn() => P::subscribe($uid, ['endpoint' => 'http://evil.test/x', 'keys' => ['p256dh' => 'x', 'auth' => 'y']], 'site'), 'cannot send');
        v13_throws(fn() => P::subscribe($uid, ['endpoint' => 'https://127.0.0.1/x', 'keys' => ['p256dh' => 'x', 'auth' => 'y']], 'site'), 'cannot send');
        $b = push_browser(); $b['sub']['keys']['auth'] = 'short';
        v13_throws(fn() => P::subscribe($uid, $b['sub'], 'site'), 'keys');
    },
    'a notification is pushed, links open the right app, and dead subscriptions are dropped' => function () {
        $f = t_db_reset_fixture(); $uid = (int)$f['buyer'];
        \DB::run('DELETE FROM push_subscriptions WHERE user_id=?', [$uid]); \DB::run('DELETE FROM push_queue WHERE user_id=?', [$uid]);
        createNotification($uid, 'order', 'Nothing yet', 'no device', '/orders/X');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM push_queue WHERE user_id=?', [$uid])['n'], 0, 'nothing queued without a device');
        $site = push_browser(); $rider = push_browser();
        P::subscribe($uid, $site['sub'], 'site'); P::subscribe($uid, $rider['sub'], 'rider');
        createNotification($uid, 'order', 'Your rider has your goods', 'Have your code ready.', '/orders/IQP-1');
        $got = [];
        P::$transport = function ($ep, $body, $headers) use (&$got, $site, $rider) {
            $b = str_contains($ep, substr($site['sub']['endpoint'], -12)) ? $site : $rider;
            $got[$ep] = json_decode(push_decrypt($b, $body), true) + ['auth' => implode("\n", $headers)];
            return $b === $rider ? 410 : 201;
        };
        try { $n = P::flush(); } finally { P::$transport = null; }
        t_equal($n, 1, 'one device took it');
        $msg = $got[$site['sub']['endpoint']];
        t_equal([$msg['title'], $msg['url']], ['Your rider has your goods', SITE_URL . '/orders/IQP-1'], 'title and a full link to the site');
        t_assert(str_contains($msg['auth'], 'Urgency: high') && str_contains($msg['auth'], 'Authorization: vapid t='), 'urgent, signed');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM push_subscriptions WHERE user_id=?', [$uid])['n'], 1, 'the 410 device was removed');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM push_queue WHERE user_id=? AND sent_at IS NULL', [$uid])['n'], 0, 'queue done');
    },
];
