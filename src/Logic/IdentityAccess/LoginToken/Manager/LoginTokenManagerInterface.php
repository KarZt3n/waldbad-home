<?php

namespace App\Logic\IdentityAccess\LoginToken\Manager;

use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;

interface LoginTokenManagerInterface
{
    public function findByHash(string $tokenHash): ?LoginToken;

    public function save(LoginToken $token): LoginToken;

    /**
     * Verbraucht die Anmeldung atomar (siehe `LoginToken::isConsumed()`); `false`, wenn sie
     * inzwischen schon verbraucht wurde.
     */
    public function consume(string $id, \DateTimeImmutable $consumedAt): bool;

    /** Verbraucht alle noch offenen Anmeldungen dieser Adresse, damit nur der neueste Code gilt. */
    public function consumeOpenForEmail(string $email, \DateTimeImmutable $consumedAt): void;

    /** Zählt einen falschen Code für diese Anmeldung (siehe `LoginToken::isLocked()`). */
    public function recordFailedAttempt(string $id): void;
}
