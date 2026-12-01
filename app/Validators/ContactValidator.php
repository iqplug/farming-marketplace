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
