<?php

namespace App\Logic\IdentityAccess\Session\UseCase;

use App\Logic\Common\AccessCodeHasher;
use App\Logic\Common\ClockInterface;
use App\Logic\IdentityAccess\LoginToken\Exception\InvalidLoginCodeException;
use App\Logic\IdentityAccess\LoginToken\Manager\LoginTokenManagerInterface;
use App\Logic\IdentityAccess\Session\Dto\AuthenticatedSession;
use App\Logic\IdentityAccess\Session\Service\SessionTokenIssuer;
use App\Logic\IdentityAccess\User\Manager\UserManagerInterface;

/**
 * Meldet mit Token (aus der Antwort auf die Anfrage) und Code (aus der Mail) in der Redaktion an
 * (siehe `App\Logic\IdentityAccess\LoginToken\Model\LoginToken`): Access- und Refresh-Token werden
 * hier zum ersten Mal für diesen Login ausgestellt (siehe `SessionTokenIssuer::issueInitial()`), die
 * Anmeldung wird dabei verbraucht. Jeder falsche Code zählt als Fehlversuch; unbekannter,
 * abgelaufener, gesperrter oder schon verwendeter Token und falscher Code liefern denselben Fehler.
 */
readonly class RedeemLoginTokenUseCase
{
    public function __construct(
        private LoginTokenManagerInterface $loginTokens,
        private UserManagerInterface $users,
        private SessionTokenIssuer $issuer,
        private AccessCodeHasher $codeHasher,
        private ClockInterface $clock,
    ) {
    }

    public function execute(string $rawToken, string $code, ?string $userAgent = null): AuthenticatedSession
    {
        $now = $this->clock->now();
        $token = $this->loginTokens->findByHash(hash('sha256', $rawToken));
        if ($token === null) {
            $this->codeHasher->verifyAgainstDummy($code);
            throw new InvalidLoginCodeException();
        }
        if ($token->isExpired($now) || $token->isConsumed() || $token->isLocked()) {
            throw new InvalidLoginCodeException();
        }
        if (!$this->codeHasher->verify($code, $token->codeHash)) {
            $this->loginTokens->recordFailedAttempt($token->id);
            throw new InvalidLoginCodeException();
        }

        $user = $this->users->findByEmail($token->email);
        if ($user === null || !$user->active) {
            throw new InvalidLoginCodeException();
        }

        if (!$this->loginTokens->consume($token->id, $now)) {
            throw new InvalidLoginCodeException();
        }
        $user = $this->users->save($user->recordLogin($now));

        return new AuthenticatedSession($user, $this->issuer->issueInitial($user->id, $userAgent));
    }
}
