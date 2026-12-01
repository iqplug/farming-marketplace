<?php

namespace IqpBox\Events;

/** Domain event stub — extend with dispatcher in a later phase. */
final class UserLoggedIn
{
    public function __construct(
        public readonly int $userId,
        public readonly string $email,
    ) {
    }
}
