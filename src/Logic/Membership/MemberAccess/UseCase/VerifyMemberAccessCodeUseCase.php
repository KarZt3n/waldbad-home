<?php

namespace App\Logic\Membership\MemberAccess\UseCase;

use App\Logic\Common\ClockInterface;
use App\Logic\Common\SecureTokenGeneratorInterface;
use App\Logic\Membership\MemberAccess\Dto\MemberAccessLoginResponse;
use App\Logic\Membership\MemberAccess\Exception\InvalidMemberAccessCodeException;
use App\Logic\Membership\MemberAccess\Manager\MemberAccessTokenManagerInterface;
use App\Logic\Membership\MemberAccess\Service\MemberAccessCodeHasher;

/**
 * Meldet mit Token (aus der Antwort auf die Anfrage) und Code (aus der Mail) bei „Meine
 * Mitgliedschaft“ an (siehe `MemberAccessToken`): Der Zugang erhält einmalig eine Sitzung, Token und
 * Code sind danach verbraucht. Jeder falsche Code zählt als Fehlversuch; unbekannter, abgelaufener,
 * gesperrter oder schon verwendeter Token und falscher Code liefern denselben Fehler.
 */
readonly class VerifyMemberAccessCodeUseCase
{
    private const int SESSION_MINUTES = 60;

    public function __construct(
        private MemberAccessTokenManagerInterface $tokens,
        private MemberAccessCodeHasher $codeHasher,
        private SecureTokenGeneratorInterface $tokenGenerator,
        private ClockInterface $clock,
    ) {
    }

    public function execute(string $rawToken, string $code): MemberAccessLoginResponse
    {
        $now = $this->clock->now();
        $token = $this->tokens->findByHash(hash('sha256', $rawToken));
        if ($token === null) {
            $this->codeHasher->verifyAgainstDummy($code);
            throw new InvalidMemberAccessCodeException();
        }
        if ($token->isExpired($now) || $token->isLocked() || $token->isAuthenticated()) {
            throw new InvalidMemberAccessCodeException();
        }
        if (!$this->codeHasher->verify($code, $token->codeHash)) {
            $this->tokens->recordFailedAttempt($token->id);
            throw new InvalidMemberAccessCodeException();
        }

        $rawSessionToken = $this->tokenGenerator->generate();
        $expiresAt = $now->modify('+'.self::SESSION_MINUTES.' minutes');
        if (!$this->tokens->authenticate($token->id, hash('sha256', $rawSessionToken), $expiresAt)) {
            throw new InvalidMemberAccessCodeException();
        }

        return new MemberAccessLoginResponse($rawSessionToken, $expiresAt);
    }
}
