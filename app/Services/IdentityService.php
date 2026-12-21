<?php

namespace IqpBox\Services;

/**
 * Identity checks (v12 Later phase; v15.11 more ID types) through Dojah's government lookups: NIN, BVN, international
 * passport (number + surname), driver's licence and voter's card (VIN). Endpoints from Dojah's documentation. OFF until DOJAH_APP_ID and DOJAH_SECRET_KEY are set
 * (DOJAH_BASE_URL defaults to https://api.dojah.io; use https://sandbox.dojah.io with sandbox keys). The user types their
 * NIN; IQP asks Dojah for the name on it and compares it with the account name. Only the last 4 digits and the result
 * are kept. A match is shown to staff in Admin → Verifications; it does not by itself give the verified badge.
 * Not yet tried against Dojah's live service: check the first few results by hand.
 */
final class IdentityService
{
    /** @var callable|null fn(string $url, array $headers): array{0:int,1:?array} — for tests */
    public static $http = null;

    public static function enabled(): bool
    {
        return trim((string)getenv('DOJAH_APP_ID')) !== '' && trim((string)getenv('DOJAH_SECRET_KEY')) !== '';
    }

    /** Dojah endpoint and query for each ID type. */
    private const LOOKUP = [
        'nin' => ['/api/v1/kyc/nin', 'nin'],
        'bvn' => ['/api/v1/kyc/bvn/full', 'bvn'],
        'passport' => ['/api/v1/kyc/passport', 'passport_number'],
        'drivers_licence' => ['/api/v1/kyc/dl', 'license_number'],
        'voters_card' => ['/api/v1/kyc/vin', 'vin'],
    ];

    public static function check(int $uid, string $type, string $number, string $surname = ''): array
    {
        if (!self::enabled()) throw new \DomainException('Identity checks are not switched on.');
        if (!isset(self::LOOKUP[$type])) throw new \DomainException('Choose NIN, BVN, international passport, driver\'s licence or voter\'s card.');
        $number = \IqpBox\Support\IdTypes::validate($type, $number);
        $surname = trim(strip_tags($surname));
        if ($type === 'passport' && mb_strlen($surname) < 2) throw new \DomainException('Enter your surname as it is on the passport.');
        $recent = (int)\DB::fetch('SELECT COUNT(*) n FROM identity_checks WHERE user_id=? AND created_at > NOW() - INTERVAL 1 DAY', [$uid])['n'];
        if ($recent >= 3) throw new \DomainException('You have tried 3 times today. Try again tomorrow or contact support.');
        $u = \DB::fetch('SELECT name FROM users WHERE id=?', [$uid]);
        $base = rtrim(trim((string)getenv('DOJAH_BASE_URL')) ?: 'https://api.dojah.io', '/');
        [$path, $param] = self::LOOKUP[$type];
        $q = [$param => $number] + ($type === 'passport' ? ['surname' => $surname] : []);
        [$code, $res] = self::get($base . $path . '?' . http_build_query($q), ['AppId: ' . trim((string)getenv('DOJAH_APP_ID')), 'Authorization: ' . trim((string)getenv('DOJAH_SECRET_KEY'))]);
        $e = is_array($res['entity'] ?? null) ? $res['entity'] : null;
        if ($code !== 200 || !$e) {
            $result = 'error'; $score = null;
        } else {
            $score = self::nameScore((string)$u['name'], self::namesFrom($e));
            $result = $score >= 80 ? 'match' : 'no_match';
        }
        \DB::insert('INSERT INTO identity_checks (user_id,id_type,id_last4,result,name_score,provider) VALUES (?,?,?,?,?,?)', [$uid, $type, substr($number, -4), $result, $score, 'dojah']);
        if ($result === 'error') throw new \DomainException('The check could not be completed. Please try again later.');
        return ['result' => $result, 'score' => $score];
    }

    /** The names on the record; each Dojah lookup spells its fields its own way. */
    private static function namesFrom(array $e): array
    {
        $out = [];
        foreach (['first_name', 'middle_name', 'last_name', 'surname', 'other_names', 'firstName', 'middleName', 'lastName', 'full_name'] as $k) {
            if (!empty($e[$k]) && is_string($e[$k])) $out[] = $e[$k];
        }
        return $out;
    }

    /** Percentage of the account's name words found among the names on the ID (first + last must both be there). */
    public static function nameScore(string $account, array $idNames): int
    {
        $norm = fn($s) => array_values(array_filter(preg_split('/[^a-z]+/', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s))));
        $mine = $norm($account); $theirs = $norm(implode(' ', $idNames));
        if (!$mine || !$theirs) return 0;
        $hit = count(array_filter($mine, fn($w) => in_array($w, $theirs, true)));
        return (int)round($hit / count($mine) * 100);
    }

    public static function latest(int $uid): ?array
    {
        return \DB::fetch('SELECT id_type, id_last4, result, created_at FROM identity_checks WHERE user_id=? ORDER BY id DESC LIMIT 1', [$uid]) ?: null;
    }

    private static function get(string $url, array $headers): array
    {
        if (is_callable(self::$http)) return (self::$http)($url, $headers);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => array_merge($headers, ['Accept: application/json'])]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode((string)$res, true) ?: null];
    }
}
