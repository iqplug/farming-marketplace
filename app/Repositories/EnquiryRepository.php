<?php

namespace IqpBox\Repositories;

final class EnquiryRepository
{
    public function create(string $name, string $email, string $subject, string $message): void
    {
        if (!dbTableExists('enquiries')) {
            return;
        }
        \DB::insert(
            'INSERT INTO enquiries (name,email,subject,message,status,created_at) VALUES (?,?,?,?,"new",NOW())',
            [$name, $email, $subject, $message]
        );
    }
}
