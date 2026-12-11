<?php

namespace App\Logic\IdentityAccess\LoginToken;

use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;

interface LoginTokenProcessorInterface
{
    public function save(LoginToken $token): LoginToken;

    /** `false`, wenn die Anmeldung inzwischen schon verbraucht wurde. */
    public function consume(string $id, \DateTimeImmutable $consumedAt): bool;

    public function consumeOpenForEmail(string $email, \DateTimeImmutable $consumedAt): void;

    public function recordFailedAttempt(string $id): void;
}
