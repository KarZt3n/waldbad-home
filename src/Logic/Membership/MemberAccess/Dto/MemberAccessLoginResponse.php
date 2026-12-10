<?php

namespace App\Logic\Membership\MemberAccess\Dto;

/**
 * Ergebnis einer erfolgreichen Anmeldung mit dem Code (siehe `VerifyMemberAccessCodeUseCase`): das
 * Sitzungsgeheimnis für das httpOnly-Cookie und sein Ablauf.
 */
readonly class MemberAccessLoginResponse
{
    public function __construct(
        public string $rawSessionToken,
        public \DateTimeImmutable $expiresAt,
    ) {
    }
}
