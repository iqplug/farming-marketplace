<?php
namespace IqpBox\Support;

/**
 * v14.7: the version of the Terms and Privacy Policy people accept when they sign up.
 * Change VERSION (and LEGAL_VERSION in src/app/31-legal.js) whenever either text changes, so new sign-ups accept the new text.
 */
final class Legal
{
    public const VERSION = '2026-12-08';

    /** null when $accepted is the current version, otherwise the message to show. */
    public static function consentError(mixed $accepted): ?string
    {
        $a = is_string($accepted) ? trim($accepted) : '';
        if ($a === '' || $a === '0' || $a === 'false') return 'Please read and accept the Terms and the Privacy Policy to create your account.';
        if ($a !== self::VERSION) return 'Our Terms or Privacy Policy changed. Please open them again, read to the end and accept.';
        return null;
    }
}
