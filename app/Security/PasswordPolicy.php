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
        return null;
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
