<?php

namespace App\Logic\Membership\MemberAccess\UseCase;

use App\Logic\Membership\MemberAccess\Manager\MemberAccessTokenManagerInterface;

/**
 * Abmelden aus „Meine Mitgliedschaft“: Der Zugang wird gelöscht, die Sitzung gilt danach nicht
 * mehr. Eine unbekannte oder schon beendete Sitzung ist kein Fehler.
 */
readonly class EndMemberAccessSessionUseCase
{
    public function __construct(private MemberAccessTokenManagerInterface $tokens)
    {
    }

    public function execute(string $rawSessionToken): void
    {
        $token = $this->tokens->findBySessionHash(hash('sha256', $rawSessionToken));
        if ($token !== null) {
            $this->tokens->delete($token->id);
        }
    }
}
