<?php

namespace IqpBox\Services;

/** The password was right and the account asks for a texted code before signing in. Carries where the code went (masked). */
final class NeedsCodeException extends \Exception
{
    public function __construct(public readonly string $sentTo, public readonly string $method = 'sms')
    {
        parent::__construct($method === 'app' ? 'Enter the 6-digit code from your authenticator app.' : 'Enter the 6-digit code we sent to ' . $sentTo . '.');
    }
}
