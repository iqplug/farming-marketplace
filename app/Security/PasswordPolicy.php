<?php

namespace IqpBox\Security;

final class PasswordPolicy
{
    public static function validate(string $password): ?string
    {
        $min = (int)(getenv('PASSWORD_MIN_LENGTH') ?: 8);

        if (strlen($password) < $min) {
            return "Password must be at least {$min} characters.";
        }
        if (!preg_match('/[A-Za-z]/', $password)) {
            return 'Password must contain at least one letter.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            return 'Password must contain at least one number.';
        }
        if (getenv('PASSWORD_REQUIRE_SPECIAL') === '1' && !preg_match('/[^A-Za-z0-9]/', $password)) {
            return 'Password must contain at least one special character.';
        }
        if (self::isCommon($password)) {
            return 'That password is too common and easy to guess. Try a few words together, or use "Suggest one".';
        }
        return null;
    }

    /** v15.24: the most guessed passwords, matched on the base word with digits and symbols trimmed off the ends
     *  ("Password123!" counts as "password"), plus runs like 11111111 or 12345678. The same list is in 30-auth.js. */
    public const COMMON = [
        'password', 'passw0rd', 'p@ssword', 'qwerty', 'qwertyuiop', 'asdfgh', 'asdfghjkl', 'zxcvbnm', 'letmein', 'iloveyou',
        'welcome', 'admin', 'administrator', 'monkey', 'dragon', 'football', 'baseball', 'soccer', 'sunshine', 'princess',
        'abc', 'abcd', 'abcdef', 'abcdefg', 'login', 'master', 'hello', 'freedom', 'whatever', 'trustno', 'superman',
        'starwars', 'secret', 'shadow', 'michael', 'jesus', 'jesuschrist', 'god', 'godisgood', 'blessed', 'blessing',
        'faith', 'grace', 'love', 'lovely', 'loveyou', 'naija', 'nigeria', 'lagos', 'abuja', 'ibadan', 'iqp', 'iqpfarms',
        'iqpbox', 'farm', 'farmer', 'farming', 'money', 'chelsea', 'arsenal', 'liverpool', 'manutd', 'barcelona',
        'mother', 'father', 'family', 'computer', 'internet', 'samsung', 'iphone', 'google', 'charlie', 'jordan',
        'killer', 'pokemon', 'batman', 'test', 'tester', 'testing', 'changeme', 'default', 'user', 'guest', 'qazwsx',
        '1q2w3e', '1q2w3e4r', 'q1w2e3r4', 'aa', 'aaa', 'aaaa', 'aaaaaa', 'abc123',
    ];

    public static function isCommon(string $password): bool
    {
        $p = strtolower($password);
        if (preg_match('/^(.)\1+$/', $p) || preg_match('/^(0?123456|9?876543|01234567)/', $p)) {
            return true;
        }
        $base = preg_replace('/^[^a-z]+|[^a-z]+$/', '', $p);
        return $base !== '' && in_array($base, self::COMMON, true);
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verifyAndRehash(string $password, string $hash): ?string
    {
        if (!password_verify($password, $hash)) {
            return null;
        }
        if (password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12])) {
            return self::hash($password);
        }
        return $hash;
    }
}
