<?php

namespace IqpBox\Validators;

use IqpBox\Security\PasswordPolicy;

final class AuthValidator
{
    public static function loginCredentials(array $input): ?string
    {
        $email = strtolower(trim($input['email'] ?? ''));
        $pass = $input['password'] ?? '';
        if ($email === '' || $pass === '') {
            return 'Email and password required.';
        }
        return null;
    }

    public static function registerInput(array $input): ?string
    {
        $name = sanitize($input['name'] ?? '');
        $email = strtolower(trim($input['email'] ?? ''));
        $pass = (string)($input['password'] ?? '');
        if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Invalid input. Name must be at least 2 characters with a valid email.';
        }
        return PasswordPolicy::validate($pass);
    }

    public static function forgotEmail(array $input): ?string
    {
        $email = strtolower(trim($input['email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'Enter a valid email.';
        }
        return null;
    }

    public static function resetPassword(array $input): ?string
    {
        $pass = (string)($input['password'] ?? '');
        $pass2 = (string)($input['password2'] ?? '');
        if ($pass !== $pass2) {
            return 'Passwords must match.';
        }
        return PasswordPolicy::validate($pass);
    }

    public static function registerRole(array $input): string
    {
        return in_array($input['role'] ?? 'buyer', ['buyer', 'farmer', 'wholesaler'], true)
            ? $input['role']
            : 'buyer';
    }

    public static function avatarForRole(string $role): string
    {
        return match ($role) {
            'farmer' => '👨‍🌾',
            'wholesaler' => '🏭',
            default => '🛒',
        };
    }
}
