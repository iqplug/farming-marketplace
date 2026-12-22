<?php

namespace IqpBox\Services;

use IqpBox\Security\Cbor;

/**
 * v15.13 Passkeys: sign in with Face ID, a fingerprint or the phone's screen lock, no password (WebAuthn level 2).
 *
 * - A signed-in buyer, seller or rider adds a passkey in Account settings (registerOptions → register).
 * - On the sign-in page "Use Face ID or fingerprint" asks the phone for any IQP passkey it holds (loginOptions → login).
 * - The phone keeps the private key; IQP stores only the public key and checks each sign-in's signature with it.
 * - Admin accounts keep password + code (they are not signed in by passkey).
 * We ask for no attestation (fmt "none"), user verification "required" (the face, finger or PIN) and a discoverable
 * credential, and accept ES256 and RS256 keys, which every current phone and computer offers.
 */
final class PasskeyService
{
    private const CHALLENGE_TTL = 300;

    public static function ready(): bool
    {
        return function_exists('dbTableExists') && dbTableExists('passkeys') && function_exists('openssl_verify');
    }

    /** The site's passkey domain: iqpbox.com for iqpbox.com and its subdomains (so rider.iqpbox.com shares them). */
    public static function rpId(?string $host = null): string
    {
        $env = trim((string)getenv('PASSKEY_RP_ID'));
        if ($env !== '') return strtolower($env);
        $h = strtolower(preg_replace('/:\d+$/', '', $host ?? (string)($_SERVER['HTTP_HOST'] ?? 'localhost')));
        if ($h === 'iqpbox.com' || str_ends_with($h, '.iqpbox.com')) return 'iqpbox.com';
        return $h;
    }

    public static function originAllowed(string $origin, string $rpId): bool
    {
        $p = parse_url($origin);
        if (!$p || empty($p['host'])) return false;
        $host = strtolower($p['host']);
        if (!($host === $rpId || str_ends_with($host, '.' . $rpId))) return false;
        if (($p['scheme'] ?? '') === 'https') return true;
        return ($p['scheme'] ?? '') === 'http' && in_array($host, ['localhost', '127.0.0.1'], true);   // local development only
    }

    public static function b64u(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
    public static function unb64u(string $s): string
    {
        $r = base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
        if ($r === false) throw new \DomainException('The passkey answer could not be read.');
        return $r;
    }

    /** A stable, private id for the account inside the passkey (no name, email or number in it). */
    public static function userHandle(int $uid): string
    {
        $k = (string)getenv('APP_KEY');
        return substr(hash_hmac('sha256', 'passkey-user:' . $uid, $k !== '' ? $k : 'iqp-passkeys', true), 0, 16);
    }

    // ── Adding a passkey ─────────────────────────────────────────────────────────────
    public static function registerOptions(array $user): array
    {
        if (!self::ready()) throw new \DomainException('Face ID and fingerprint sign-in is not switched on yet.');
        if (in_array($user['role'] ?? '', ['admin', 'superadmin'], true)) throw new \DomainException('Admin accounts sign in with a password and a code.');
        $ch = random_bytes(32);
        $_SESSION['passkey_reg'] = ['c' => self::b64u($ch), 'uid' => (int)$user['id'], 'at' => time()];
        $exclude = array_map(fn($r) => ['type' => 'public-key', 'id' => $r['credential_id']], \DB::fetchAll('SELECT credential_id FROM passkeys WHERE user_id=?', [(int)$user['id']]));
        return [
            'challenge' => self::b64u($ch),
            'rp' => ['id' => self::rpId(), 'name' => 'IQP Farms'],
            'user' => ['id' => self::b64u(self::userHandle((int)$user['id'])), 'name' => (string)($user['email'] ?? 'IQP account'), 'displayName' => (string)($user['name'] ?? 'IQP account')],
            'pubKeyCredParams' => [['type' => 'public-key', 'alg' => -7], ['type' => 'public-key', 'alg' => -257]],
            'authenticatorSelection' => ['residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'],
            'attestation' => 'none',
            'timeout' => 120000,
            'excludeCredentials' => $exclude,
        ];
    }

    /** @param array{id:string,clientDataJSON:string,attestationObject:string,name?:string} $in */
    public static function register(array $user, array $in): array
    {
        $st = $_SESSION['passkey_reg'] ?? null;
        unset($_SESSION['passkey_reg']);
        if (!$st || (int)$st['uid'] !== (int)$user['id'] || time() - (int)$st['at'] > self::CHALLENGE_TTL) throw new \DomainException('That took too long. Try adding the passkey again.');
        $rpId = self::rpId();
        $cd = self::clientData((string)($in['clientDataJSON'] ?? ''), 'webauthn.create', (string)$st['c'], $rpId);
        $att = Cbor::decode(self::unb64u((string)($in['attestationObject'] ?? '')));
        if (!is_array($att) || !isset($att['authData'])) throw new \DomainException('The passkey answer could not be read.');
        $a = self::authData((string)$att['authData'], $rpId, true);
        if (!$a['cred']) throw new \DomainException('The phone did not send a new passkey.');
        [$credId, $pem, $alg] = $a['cred'];
        $id = self::b64u($credId);
        if (isset($in['id']) && $in['id'] !== $id) throw new \DomainException('The passkey answer does not match.');
        if (\DB::fetch('SELECT id FROM passkeys WHERE credential_id=?', [$id])) throw new \DomainException('This passkey is already added.');
        if ((int)\DB::fetch('SELECT COUNT(*) n FROM passkeys WHERE user_id=?', [(int)$user['id']])['n'] >= 10) throw new \DomainException('You can keep up to 10 passkeys. Remove one first.');
        $name = trim(strip_tags((string)($in['name'] ?? ''))) ?: self::guessName((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        \DB::insert('INSERT INTO passkeys (user_id, credential_id, public_key, alg, sign_count, name) VALUES (?,?,?,?,?,?)',
            [(int)$user['id'], $id, $pem, $alg, $a['count'], mb_substr($name, 0, 80)]);
        if (function_exists('audit')) audit('passkey.add', 'user', (int)$user['id'], null, ['name' => $name]);
        if (function_exists('createNotification')) createNotification((int)$user['id'], 'system', 'Passkey added',
            'You can now sign in with ' . $name . '. If this was not you, remove it in Account settings and change your password.', '/dashboard');
        unset($cd);
        return self::list((int)$user['id']);
    }

    // ── Signing in with a passkey ────────────────────────────────────────────────────
    public static function loginOptions(): array
    {
        if (!self::ready()) throw new \DomainException('Face ID and fingerprint sign-in is not switched on yet.');
        $ch = random_bytes(32);
        $_SESSION['passkey_login'] = ['c' => self::b64u($ch), 'at' => time()];
        return ['challenge' => self::b64u($ch), 'rpId' => self::rpId(), 'userVerification' => 'required', 'timeout' => 120000, 'allowCredentials' => []];
    }

    /**
     * Checks the phone's signed answer and returns the user row to sign in.
     * @param array{id:string,clientDataJSON:string,authenticatorData:string,signature:string,userHandle?:string} $in
     */
    public static function login(array $in): array
    {
        $st = $_SESSION['passkey_login'] ?? null;
        unset($_SESSION['passkey_login']);   // one answer per challenge
        if (!$st || time() - (int)$st['at'] > self::CHALLENGE_TTL) throw new \DomainException('That took too long. Try again.');
        $ip = \IqpBox\Security\ClientIp::get();
        if (!\IqpBox\Security\RateLimiter::hit('passkey_login', $ip, 20, 900)) throw new \DomainException('Too many tries. Wait 15 minutes, or sign in with your password.');
        $row = \DB::fetch('SELECT * FROM passkeys WHERE credential_id=?', [(string)($in['id'] ?? '')]);
        if (!$row) throw new \DomainException('This passkey is not on any IQP account. Sign in with your password, then add it in Account settings.');
        $rpId = self::rpId();
        $cdRaw = self::unb64u((string)($in['clientDataJSON'] ?? ''));
        self::clientData((string)$in['clientDataJSON'], 'webauthn.get', (string)$st['c'], $rpId);
        $adRaw = self::unb64u((string)($in['authenticatorData'] ?? ''));
        $a = self::authData($adRaw, $rpId, false);
        if (!empty($in['userHandle']) && !hash_equals(self::userHandle((int)$row['user_id']), self::unb64u((string)$in['userHandle']))) {
            throw new \DomainException('This passkey does not match the account.');
        }
        $ok = openssl_verify($adRaw . hash('sha256', $cdRaw, true), self::unb64u((string)($in['signature'] ?? '')), (string)$row['public_key'], OPENSSL_ALGO_SHA256);
        if ($ok !== 1) throw new \DomainException('The passkey check failed. Try again, or sign in with your password.');
        // a counter that goes backwards means the key was copied: refuse (phones that always send 0 are fine)
        if ((int)$row['sign_count'] > 0 && $a['count'] <= (int)$row['sign_count']) {
            if (function_exists('audit')) audit('passkey.cloned', 'user', (int)$row['user_id'], null, ['passkey' => (int)$row['id']]);
            throw new \DomainException('This passkey looks copied, so it was not accepted. Sign in with your password.');
        }
        $u = \DB::fetch('SELECT * FROM users WHERE id=?', [(int)$row['user_id']]);
        if (!$u || strtolower((string)$u['status']) !== 'active') throw new \DomainException('This account cannot sign in. Contact support.');
        if (in_array($u['role'], ['admin', 'superadmin'], true)) throw new \DomainException('Admin accounts sign in with a password and a code.');
        \DB::run('UPDATE passkeys SET sign_count=?, last_used_at=NOW() WHERE id=?', [$a['count'], (int)$row['id']]);
        return $u;
    }

    public static function list(int $uid): array
    {
        if (!self::ready()) return [];
        return array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'created_at' => $r['created_at'], 'last_used_at' => $r['last_used_at']],
            \DB::fetchAll('SELECT id, name, created_at, last_used_at FROM passkeys WHERE user_id=? ORDER BY id DESC', [$uid]));
    }

    public static function remove(int $uid, int $id): array
    {
        if (\DB::run('DELETE FROM passkeys WHERE id=? AND user_id=?', [$id, $uid]) !== 1) throw new \DomainException('Passkey not found.');
        if (function_exists('audit')) audit('passkey.remove', 'user', $uid, ['passkey' => $id], null);
        return self::list($uid);
    }

    // ── checks ───────────────────────────────────────────────────────────────────────
    private static function clientData(string $b64, string $type, string $challenge, string $rpId): array
    {
        $cd = json_decode(self::unb64u($b64), true);
        if (!is_array($cd)) throw new \DomainException('The passkey answer could not be read.');
        if (($cd['type'] ?? '') !== $type) throw new \DomainException('The passkey answer is of the wrong kind.');
        if (!hash_equals($challenge, (string)($cd['challenge'] ?? ''))) throw new \DomainException('That passkey answer is old. Try again.');
        if (!self::originAllowed((string)($cd['origin'] ?? ''), $rpId)) throw new \DomainException('That passkey answer came from another website.');
        if (!empty($cd['crossOrigin'])) throw new \DomainException('That passkey answer came from another website.');
        return $cd;
    }

    /** rpIdHash, user present + verified, counter, and on registration the new key. */
    private static function authData(string $ad, string $rpId, bool $withKey): array
    {
        if (strlen($ad) < 37) throw new \DomainException('The passkey answer could not be read.');
        if (!hash_equals(hash('sha256', $rpId, true), substr($ad, 0, 32))) throw new \DomainException('That passkey belongs to another website.');
        $flags = ord($ad[32]);
        if (!($flags & 0x01)) throw new \DomainException('The phone did not confirm you were there.');
        if (!($flags & 0x04)) throw new \DomainException('Your face, finger or screen lock was not checked. Try again.');
        $count = unpack('N', substr($ad, 33, 4))[1];
        $cred = null;
        if ($withKey) {
            if (!($flags & 0x40) || strlen($ad) < 55) throw new \DomainException('The phone did not send a new passkey.');
            $len = unpack('n', substr($ad, 53, 2))[1];
            $credId = substr($ad, 55, $len);
            $pos = 55 + $len;
            $cose = Cbor::decode($ad, $pos);
            if (!is_array($cose)) throw new \DomainException('The passkey key could not be read.');
            [$pem, $alg] = self::coseToPem($cose);
            $cred = [$credId, $pem, $alg];
        }
        return ['count' => (int)$count, 'cred' => $cred];
    }

    /** COSE public key → PEM for openssl. EC P-256 (ES256) or RSA (RS256). */
    public static function coseToPem(array $k): array
    {
        $kty = $k[1] ?? null; $alg = (int)($k[3] ?? 0);
        if ($kty === 2 && $alg === -7 && ($k[-1] ?? null) === 1 && strlen((string)($k[-2] ?? '')) === 32 && strlen((string)($k[-3] ?? '')) === 32) {
            $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $k[-2] . $k[-3];
            return [self::pem($der), -7];
        }
        if ($kty === 3 && $alg === -257 && isset($k[-1], $k[-2])) {
            $n = (string)$k[-1]; $e = (string)$k[-2];
            if (ord($n[0]) > 0x7f) $n = "\x00" . $n;
            if (ord($e[0]) > 0x7f) $e = "\x00" . $e;
            $seq = self::der(0x30, self::der(0x02, $n) . self::der(0x02, $e));
            $algId = hex2bin('300d06092a864886f70d0101010500');
            $der = self::der(0x30, $algId . self::der(0x03, "\x00" . $seq));
            return [self::pem($der), -257];
        }
        throw new \DomainException('This kind of passkey is not supported yet. Try another device.');
    }

    private static function der(int $tag, string $v): string
    {
        $l = strlen($v);
        if ($l < 128) $len = chr($l);
        else { $b = ltrim(pack('N', $l), "\x00"); $len = chr(0x80 | strlen($b)) . $b; }
        return chr($tag) . $len . $v;
    }

    private static function pem(string $der): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function guessName(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'iPhone') => 'iPhone (Face ID / Touch ID)',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android phone (fingerprint / face)',
            str_contains($ua, 'Macintosh') => 'Mac (Touch ID)',
            str_contains($ua, 'Windows') => 'Windows Hello',
            default => 'Passkey',
        };
    }
}
