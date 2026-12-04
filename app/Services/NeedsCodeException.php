<?php

namespace IqpBox\Services;

/** The password was right and the account asks for a texted code before signing in. Carries where the code went (masked). */
final class NeedsCodeException extends \Exception
{
    public function __construct(public readonly string $sentTo)
    {
        parent::__construct('Enter the 6-digit code we sent to ' . $sentTo . '.');
    }
}
