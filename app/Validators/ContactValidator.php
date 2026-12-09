<?php

namespace IqpBox\Validators;

final class ContactValidator
{
    public static function enquiry(array $input): ?string
    {
        $name = sanitize($input['name'] ?? $input['c_name'] ?? '');
        $email = sanitize($input['email'] ?? $input['c_email'] ?? '');
        $message = sanitize($input['message'] ?? $input['c_message'] ?? '');
        if ($name === '' || $email === '' || $message === '') {
            return 'Name, email and message are required.';
        }
        // Full scan (Dec 2026): a very long name crashed the form, and any text was accepted as an email address.
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) return 'Enter a valid email address.';
        if (mb_strlen($name) > 120) return 'Name is too long (120 characters at most).';
        if (mb_strlen(sanitize($input['subject'] ?? $input['c_subject'] ?? '')) > 200) return 'Subject is too long (200 characters at most).';
        if (mb_strlen($message) > 5000) return 'Message is too long (5,000 characters at most).';
        return null;
    }

    public static function normalized(array $input): array
    {
        return [
            'name' => sanitize($input['name'] ?? $input['c_name'] ?? ''),
            'email' => sanitize($input['email'] ?? $input['c_email'] ?? ''),
            'subject' => sanitize($input['subject'] ?? $input['c_subject'] ?? 'Website enquiry'),
            'message' => sanitize($input['message'] ?? $input['c_message'] ?? ''),
        ];
    }
}
