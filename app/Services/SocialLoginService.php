<?php

namespace IqpBox\Services;

/**
 * v15.13 "Continue with Google / Facebook / Apple / TikTok".
 *
 * A provider appears on the sign-in page only when its keys are in .env:
 *   Google    GOOGLE_CLIENT_ID, GOOGLE_CLIENT_SECRET
 *   Facebook  FACEBOOK_APP_ID, FACEBOOK_APP_SECRET
 *   Apple     APPLE_CLIENT_ID (the Services ID), APPLE_TEAM_ID, APPLE_KEY_ID, APPLE_PRIVATE_KEY_PATH (the .p8 file, kept
 *             outside public_html)
 *   TikTok    TIKTOK_CLIENT_KEY, TIKTOK_CLIENT_SECRET
 * Each provider's app must list this return address: https://iqpbox.com/api/social.php?provider=<name>
 *
 * Who is signed in:
 *  1. an outside account already connected to an IQP account → that IQP account;
 *  2. otherwise, Google and Apple (which confirm the email) with the email of an IQP account → connect and sign in;
 *  3. otherwise, with an email → a new buyer account (the sign-in page says continuing accepts the Terms and Privacy Policy);
 *  4. TikTok gives no email, and Facebook may not: those connect from Account settings first ("Connect TikTok").
 * Admin accounts never sign in this way. Not yet tried against the providers' live services.
 */
final class SocialLoginService
{
    /** @var callable|null test hook: fn(string $method, string $url, array $headers, ?array $form): [int, ?array] */
    public static $http = null;

    public const LABELS = ['google' => 'Google', 'facebook' => 'Facebook', 'apple' => 'Apple', 'tiktok' => 'TikTok'];

    public static function configured(string $p): bool
    {
        $e = fn(string $k) => trim((string)getenv($k)) !== '';
        return match ($p) {
            'google' => $e('GOOGLE_CLIENT_ID') && $e('GOOGLE_CLIENT_SECRET'),
            'facebook' => $e('FACEBOOK_APP_ID') && $e('FACEBOOK_APP_SECRET'),
            'apple' => $e('APPLE_CLIENT_ID') && $e('APPLE_TEAM_ID') && $e('APPLE_KEY_ID') && $e('APPLE_PRIVATE_KEY_PATH'),
            'tiktok' => $e('TIKTOK_CLIENT_KEY') && $e('TIKTOK_CLIENT_SECRET'),
            default => false,
        };
    }

    /** [{id, label}] of the providers switched on, for the sign-in page. */
    public static function providers(): array
    {
        if (!function_exists('dbTableExists') || !dbTableExists('social_logins')) return [];
        $out = [];
        foreach (self::LABELS as $id => $label) if (self::configured($id)) $out[] = ['id' => $id, 'label' => $label];
        return $out;
    }

    public static function redirectUri(string $p): string
    {
        $base = rtrim((string)(getenv('APP_URL') ?: ((($_SERVER['HTTPS'] ?? '') === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'iqpbox.com'))), '/');
        return $base . '/api/social.php?provider=' . $p;
    }

    /** The address to send the person to. $linkUid: connect to this signed-in account instead of signing in. */
    public static function start(string $p, ?int $linkUid = null, string $next = '/dashboard'): string
    {
        if (!self::configured($p)) throw new \DomainException('Sign in with ' . (self::LABELS[$p] ?? 'that') . ' is not switched on yet.');
        $state = PasskeyService::b64u(random_bytes(24));
        $verifier = PasskeyService::b64u(random_bytes(32));
        $_SESSION['social'] = ['p' => $p, 'state' => $state, 'v' => $verifier, 'at' => time(), 'link' => $linkUid, 'next' => self::safeNext($next)];
        $challenge = PasskeyService::b64u(hash('sha256', $verifier, true));
        $redir = self::redirectUri($p);
        return match ($p) {
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query(['client_id' => getenv('GOOGLE_CLIENT_ID'), 'redirect_uri' => $redir, 'response_type' => 'code',
                'scope' => 'openid email profile', 'state' => $state, 'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'prompt' => 'select_account']),
            'facebook' => 'https://www.facebook.com/v25.0/dialog/oauth?' . http_build_query(['client_id' => getenv('FACEBOOK_APP_ID'), 'redirect_uri' => $redir, 'response_type' => 'code',
                'scope' => 'email,public_profile', 'state' => $state]),
            'apple' => 'https://appleid.apple.com/auth/authorize?' . http_build_query(['client_id' => getenv('APPLE_CLIENT_ID'), 'redirect_uri' => $redir, 'response_type' => 'code',
                'scope' => 'name email', 'response_mode' => 'form_post', 'state' => $state]),
            'tiktok' => 'https://www.tiktok.com/v2/auth/authorize/?' . http_build_query(['client_key' => getenv('TIKTOK_CLIENT_KEY'), 'redirect_uri' => $redir, 'response_type' => 'code',
                'scope' => 'user.info.basic', 'state' => $state]),
        };
    }

    /**
     * The provider sent the person back. Returns ['user' => row, 'next' => path, 'linked' => bool].
     * @param array $q the query (or Apple's form post): code, state, error, user
     */
    public static function finish(string $p, array $q): array
    {
        $st = $_SESSION['social'] ?? null;
        unset($_SESSION['social']);
        if (!empty($q['error'])) throw new \DomainException('Sign-in was cancelled.');
        if (!$st || $st['p'] !== $p || !hash_equals((string)$st['state'], (string)($q['state'] ?? '')) || time() - (int)$st['at'] > 600) {
            throw new \DomainException('That sign-in link is old. Try again.');
        }
        $code = (string)($q['code'] ?? '');
        if ($code === '') throw new \DomainException('Sign-in was cancelled.');
        $id = self::identity($p, $code, (string)$st['v'], $q);   // ['sub','email','email_verified','name']
        if ($id['sub'] === '') throw new \DomainException('The provider did not say who you are. Try again.');

        $link = \DB::fetch('SELECT user_id FROM social_logins WHERE provider=? AND subject=?', [$p, $id['sub']]);
        if (!empty($st['link'])) {                                  // connecting from Account settings
            if ($link && (int)$link['user_id'] !== (int)$st['link']) throw new \DomainException('That ' . self::LABELS[$p] . ' account is already connected to another IQP account.');
            if (!$link) \DB::insert('INSERT INTO social_logins (user_id, provider, subject, email) VALUES (?,?,?,?)', [(int)$st['link'], $p, $id['sub'], $id['email'] ?: null]);
            if (function_exists('audit')) audit('social.connect', 'user', (int)$st['link'], null, ['provider' => $p]);
            return ['user' => \DB::fetch('SELECT * FROM users WHERE id=?', [(int)$st['link']]), 'next' => '/dashboard', 'linked' => true];
        }
        if ($link) {
            \DB::run('UPDATE social_logins SET last_used_at=NOW() WHERE provider=? AND subject=?', [$p, $id['sub']]);
            return ['user' => \DB::fetch('SELECT * FROM users WHERE id=?', [(int)$link['user_id']]), 'next' => $st['next'], 'linked' => false];
        }
        $email = strtolower(trim((string)$id['email']));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \DomainException(self::LABELS[$p] . ' did not share an email address. Sign in with your email first, then connect ' . self::LABELS[$p] . ' in Account settings.');
        }
        $existing = \DB::fetch('SELECT * FROM users WHERE LOWER(email)=?', [$email]);
        if ($existing) {
            // only a provider that confirms the email may join an existing account (otherwise anyone could claim it)
            if (!$id['email_verified']) throw new \DomainException('An IQP account already uses ' . $email . '. Sign in with your password, then connect ' . self::LABELS[$p] . ' in Account settings.');
            if (in_array($existing['role'], ['admin', 'superadmin'], true)) throw new \DomainException('Admin accounts sign in with a password and a code.');
            \DB::insert('INSERT INTO social_logins (user_id, provider, subject, email) VALUES (?,?,?,?)', [(int)$existing['id'], $p, $id['sub'], $email]);
            if (function_exists('audit')) audit('social.connect', 'user', (int)$existing['id'], null, ['provider' => $p, 'by' => 'verified email']);
            return ['user' => $existing, 'next' => $st['next'], 'linked' => false];
        }
        // a new buyer account; continuing accepted the Terms and Privacy Policy shown under the buttons
        $name = trim(strip_tags((string)$id['name'])) ?: ucfirst(strtok($email, '@'));
        $uid = (int)\DB::insert('INSERT INTO users (name,email,password,role,avatar,verified,status) VALUES (?,?,?,?,?,0,"active")',
            [mb_substr($name, 0, 100), $email, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), 'buyer', '👤']);
        \DB::run('UPDATE users SET terms_version=?, terms_accepted_at=NOW() WHERE id=?', [\IqpBox\Support\Legal::VERSION, $uid]);
        \DB::insert('INSERT INTO social_logins (user_id, provider, subject, email) VALUES (?,?,?,?)', [$uid, $p, $id['sub'], $email]);
        if (function_exists('audit')) audit('social.signup', 'user', $uid, null, ['provider' => $p]);
        return ['user' => \DB::fetch('SELECT * FROM users WHERE id=?', [$uid]), 'next' => $st['next'], 'linked' => false];
    }

    public static function connected(int $uid): array
    {
        if (!function_exists('dbTableExists') || !dbTableExists('social_logins')) return [];
        return array_column(\DB::fetchAll('SELECT provider FROM social_logins WHERE user_id=?', [$uid]), 'provider');
    }

    public static function disconnect(int $uid, string $p): void
    {
        \DB::run('DELETE FROM social_logins WHERE user_id=? AND provider=?', [$uid, $p]);
        if (function_exists('audit')) audit('social.disconnect', 'user', $uid, ['provider' => $p], null);
    }

    // ── the providers ────────────────────────────────────────────────────────────────
    private static function identity(string $p, string $code, string $verifier, array $q): array
    {
        $redir = self::redirectUri($p);
        switch ($p) {
            case 'google':
                [$c, $t] = self::http('POST', 'https://oauth2.googleapis.com/token', [], ['code' => $code, 'client_id' => getenv('GOOGLE_CLIENT_ID'),
                    'client_secret' => getenv('GOOGLE_CLIENT_SECRET'), 'redirect_uri' => $redir, 'grant_type' => 'authorization_code', 'code_verifier' => $verifier]);
                if ($c !== 200 || empty($t['access_token'])) throw new \DomainException('Google sign-in did not finish. Try again.');
                [$c, $u] = self::http('GET', 'https://openidconnect.googleapis.com/v1/userinfo', ['Authorization: Bearer ' . $t['access_token']], null);
                if ($c !== 200 || !$u) throw new \DomainException('Google sign-in did not finish. Try again.');
                return ['sub' => (string)($u['sub'] ?? ''), 'email' => (string)($u['email'] ?? ''), 'email_verified' => !empty($u['email_verified']), 'name' => (string)($u['name'] ?? '')];
            case 'facebook':
                [$c, $t] = self::http('GET', 'https://graph.facebook.com/v25.0/oauth/access_token?' . http_build_query(['client_id' => getenv('FACEBOOK_APP_ID'),
                    'client_secret' => getenv('FACEBOOK_APP_SECRET'), 'redirect_uri' => $redir, 'code' => $code]), [], null);
                if ($c !== 200 || empty($t['access_token'])) throw new \DomainException('Facebook sign-in did not finish. Try again.');
                $proof = hash_hmac('sha256', (string)$t['access_token'], (string)getenv('FACEBOOK_APP_SECRET'));
                [$c, $u] = self::http('GET', 'https://graph.facebook.com/me?' . http_build_query(['fields' => 'id,name,email', 'access_token' => $t['access_token'], 'appsecret_proof' => $proof]), [], null);
                if ($c !== 200 || !$u) throw new \DomainException('Facebook sign-in did not finish. Try again.');
                // Facebook does not promise the email is confirmed, so it never joins an existing account by email
                return ['sub' => (string)($u['id'] ?? ''), 'email' => (string)($u['email'] ?? ''), 'email_verified' => false, 'name' => (string)($u['name'] ?? '')];
            case 'apple':
                [$c, $t] = self::http('POST', 'https://appleid.apple.com/auth/token', [], ['client_id' => getenv('APPLE_CLIENT_ID'), 'client_secret' => self::appleSecret(),
                    'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redir]);
                if ($c !== 200 || empty($t['id_token'])) throw new \DomainException('Apple sign-in did not finish. Try again.');
                // the id_token came straight from Apple over HTTPS in answer to our own request, so its contents are Apple's
                $claims = json_decode(PasskeyService::unb64u(explode('.', (string)$t['id_token'])[1] ?? ''), true) ?: [];
                if (($claims['iss'] ?? '') !== 'https://appleid.apple.com' || ($claims['aud'] ?? '') !== getenv('APPLE_CLIENT_ID')) throw new \DomainException('Apple sign-in did not finish. Try again.');
                $first = json_decode((string)($q['user'] ?? ''), true);   // Apple sends the name only the first time
                $name = trim((string)($first['name']['firstName'] ?? '') . ' ' . (string)($first['name']['lastName'] ?? ''));
                $verified = ($claims['email_verified'] ?? false) === true || ($claims['email_verified'] ?? '') === 'true';
                return ['sub' => (string)($claims['sub'] ?? ''), 'email' => (string)($claims['email'] ?? ''), 'email_verified' => $verified, 'name' => $name];
            case 'tiktok':
                [$c, $t] = self::http('POST', 'https://open.tiktokapis.com/v2/oauth/token/', [], ['client_key' => getenv('TIKTOK_CLIENT_KEY'), 'client_secret' => getenv('TIKTOK_CLIENT_SECRET'),
                    'code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $redir]);
                if ($c !== 200 || empty($t['access_token'])) throw new \DomainException('TikTok sign-in did not finish. Try again.');
                [$c, $u] = self::http('GET', 'https://open.tiktokapis.com/v2/user/info/?fields=open_id,display_name', ['Authorization: Bearer ' . $t['access_token']], null);
                $d = $u['data']['user'] ?? [];
                if ($c !== 200 || empty($d['open_id'])) throw new \DomainException('TikTok sign-in did not finish. Try again.');
                return ['sub' => (string)$d['open_id'], 'email' => '', 'email_verified' => false, 'name' => (string)($d['display_name'] ?? '')];
        }
        throw new \DomainException('Unknown sign-in provider.');
    }

    /** Apple's client secret: a short-lived ES256 token signed with the .p8 key. */
    private static function appleSecret(): string
    {
        $key = @file_get_contents((string)getenv('APPLE_PRIVATE_KEY_PATH'));
        if (!$key) throw new \DomainException('Apple sign-in is not set up correctly (key file missing).');
        $h = PasskeyService::b64u(json_encode(['alg' => 'ES256', 'kid' => getenv('APPLE_KEY_ID')]));
        $c = PasskeyService::b64u(json_encode(['iss' => getenv('APPLE_TEAM_ID'), 'iat' => time(), 'exp' => time() + 300, 'aud' => 'https://appleid.apple.com', 'sub' => getenv('APPLE_CLIENT_ID')]));
        if (!openssl_sign("$h.$c", $der, $key, OPENSSL_ALGO_SHA256)) throw new \DomainException('Apple sign-in is not set up correctly (key).');
        return "$h.$c." . PasskeyService::b64u(self::derToRaw($der));
    }

    /** ECDSA signature: DER (openssl) → the 64 raw bytes JWT wants. */
    private static function derToRaw(string $der): string
    {
        $pos = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7f) : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]); $int = substr($der, $pos + 2, $len); $pos += 2 + $len;
            $out .= str_pad(ltrim($int, "\x00"), 32, "\x00", STR_PAD_LEFT);
        }
        return $out;
    }

    private static function safeNext(string $n): string
    {
        return preg_match('#^/[A-Za-z0-9/_\-]*$#', $n) && !str_starts_with($n, '//') ? $n : '/dashboard';
    }

    private static function http(string $method, string $url, array $headers, ?array $form): array
    {
        if (is_callable(self::$http)) return (self::$http)($method, $url, $headers, $form);
        $ch = curl_init($url);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => array_merge($headers, ['Accept: application/json'])];
        if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = http_build_query($form ?? []); }
        curl_setopt_array($ch, $opt);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode((string)$res, true) ?: null];
    }
}
