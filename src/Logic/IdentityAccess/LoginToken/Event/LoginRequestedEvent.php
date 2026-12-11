<?php

namespace App\Logic\IdentityAccess\LoginToken\Event;

/**
 * Trägt nur den Hash des Browser-Tokens (siehe `RequestLoginUseCase`), nie den Token selbst — die
 * Nachricht liegt bis zur Verarbeitung in der Queue.
 */
readonly class LoginRequestedEvent
{
    public function __construct(
        public string $email,
        public string $tokenHash,
    ) {
    }
}
