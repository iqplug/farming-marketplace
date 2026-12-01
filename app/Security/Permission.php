<?php

namespace IqpBox\Security;

final class Permission
{
    private const ADMIN = ['admin', 'superadmin'];
    private const SELLER = ['farmer', 'wholesaler', 'admin', 'superadmin'];
    private const BUYER = ['buyer', 'admin', 'superadmin'];

    public static function role(): string
    {
        return (string)(auth()['role'] ?? '');
    }

    public static function isAdmin(): bool
    {
        return in_array(self::role(), self::ADMIN, true);
    }

    public static function isSeller(): bool
    {
        return isLoggedIn() && in_array(self::role(), self::SELLER, true);
    }

    public static function isBuyer(): bool
    {
        return isLoggedIn() && in_array(self::role(), self::BUYER, true);
    }

    public static function hasRole(string ...$roles): bool
    {
        return in_array(self::role(), $roles, true);
    }

    public static function can(string $permission): bool
    {
        return match ($permission) {
            'admin.access' => self::isAdmin(),
            'seller.access' => self::isSeller(),
            'buyer.access' => self::isBuyer(),
            'market.sync' => self::isAdmin(),
            'import.csv' => self::isAdmin(),
            default => false,
        };
    }

    public static function authorize(string $permission): void
    {
        if (!self::can($permission)) {
            throw new \RuntimeException('Permission denied: ' . $permission);
        }
    }
}
