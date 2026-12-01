<?php

namespace IqpBox\Helpers;

use IqpBox\Helpers\RedirectHelper;

final class ActionGuard
{
    public static function requireLogin(string $redirect = '/index.html'): void
    {
        requireLogin($redirect);
    }

    public static function requireAdmin(string $redirect = '/admin/login.php'): void
    {
        if (!\IqpBox\Security\Permission::isAdmin()) {
            flash('error', 'Admin access required.');
            RedirectHelper::afterPost($redirect);
        }
    }

    public static function requireTable(string $table, string $message, string $redirect = '/admin/'): void
    {
        if (!dbTableExists($table)) {
            flash('error', $message);
            RedirectHelper::afterPost($redirect);
        }
    }
}
