<?php

namespace IqpBox\Security;

final class Permission
{
    private const ADMIN = ['admin', 'superadmin'];
    private const SELLER = ['farmer', 'wholesaler', 'admin', 'superadmin'];
    private const BUYER = ['buyer', 'admin', 'superadmin'];

    private const MANAGED_BY_ADMIN = ['buyer', 'farmer', 'wholesaler', 'seller'];

    public static function role(): string
    {
        return self::roleOf(auth() ?? []);
    }

    public static function roleOf(array $user): string
    {
        return (string)($user['role'] ?? '');
    }

    /**
     * May $actor change $target (status, or role to $newRole)?
     * Superadmin: anyone except themselves, and never the last active superadmin out of that role or status.
     * Admin: buyers and sellers only, and only into buyer/seller roles. Nobody manages their own account.
     */
    public static function canManageUser(array $actor, array $target, ?string $newRole = null): bool
    {
        if ((int)($actor['id'] ?? 0) === (int)($target['id'] ?? -1)) {
            return false;
        }
        $a = self::roleOf($actor);
        $t = self::roleOf($target);
        if ($a === 'superadmin') {
            if ($t === 'superadmin' && $newRole !== 'superadmin') {
                $others = (int)(\DB::fetch("SELECT COUNT(*) n FROM users WHERE role='superadmin' AND LOWER(status)='active' AND id<>?", [(int)$target['id']])['n'] ?? 0);
                return $others > 0;
            }
            return true;
        }
        if ($a === 'admin') {
            return in_array($t, self::MANAGED_BY_ADMIN, true) && ($newRole === null || in_array($newRole, self::MANAGED_BY_ADMIN, true));
        }
        return false;
    }

    public static function canFor(array $user, string $permission): bool
    {
        $r = self::roleOf($user);
        return match ($permission) {
            'admin.access', 'crm.access', 'market.sync', 'import.csv' => in_array($r, self::ADMIN, true),
            'settings.edit', 'payment.mark_paid', 'admins.manage' => $r === 'superadmin',
            'seller.access' => in_array($r, self::SELLER, true),
            'buyer.access' => in_array($r, self::BUYER, true),
            default => false,
        };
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
        return isLoggedIn() && self::canFor(auth(), $permission);
    }

    public static function authorize(string $permission): void
    {
        if (!self::can($permission)) {
            throw new \RuntimeException('Permission denied: ' . $permission);
        }
    }
}
