<?php

namespace IqpBox\Helpers;

final class RedirectHelper
{
    public static function afterPost(string $fallback = '/'): never
    {
        $target = sanitize($_POST['redirect'] ?? '');
        // Full scan (Dec 2026): "//other-site.example" also starts with "/" but leaves the site; only same-site paths pass.
        if ($target !== '' && str_starts_with($target, '/') && !str_starts_with($target, '//') && !preg_match('#^/\\\\|[\\r\\n\\\\]#', $target)) {
            self::bustAdminCacheIfNeeded($target, $fallback);
            redirect($target);
        }

        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        if ($referer !== '') {
            $host = parse_url($referer, PHP_URL_HOST);
            $self = $_SERVER['HTTP_HOST'] ?? '';
            if ($host && $self && strcasecmp($host, $self) === 0) {
                self::bustAdminCacheIfNeeded($referer, $fallback);
                redirect($referer);
            }
        }

        self::bustAdminCacheIfNeeded('', $fallback);
        redirect($fallback);
    }

    private static function bustAdminCacheIfNeeded(string $target, string $fallback): void
    {
        if (
            str_contains($target, '/admin')
            || str_contains($fallback, '/admin')
            || str_contains($_SERVER['HTTP_REFERER'] ?? '', '/admin')
        ) {
            \IqpBox\Repositories\DashboardStatsRepository::bustCache();
        }
    }
}
