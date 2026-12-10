<?php

namespace App\Data\Membership\MemberAccess\Mapper;

use App\Data\Membership\MemberAccess\Entity\MemberAccessTokenEntity;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;

readonly class MemberAccessTokenMapper
{
    public function toModel(MemberAccessTokenEntity $entity): MemberAccessToken
    {
        return new MemberAccessToken(
            id: $entity->getId(),
            email: $entity->getEmail(),
            tokenHash: $entity->getTokenHash(),
            expiresAt: $entity->getExpiresAt(),
            primaryMemberNumber: $entity->getPrimaryMemberNumber(),
            codeHash: $entity->getCodeHash(),
            payerMemberId: $entity->getPayerMemberId(),
            failedAttempts: $entity->getFailedAttempts(),
            sessionHash: $entity->getSessionHash(),
        );
    }

    public function createEntity(MemberAccessToken $token): MemberAccessTokenEntity
    {
        return new MemberAccessTokenEntity(
            id: $token->id,
            email: $token->email,
            tokenHash: $token->tokenHash,
            expiresAt: $token->expiresAt,
            primaryMemberNumber: $token->primaryMemberNumber,
            codeHash: $token->codeHash,
            payerMemberId: $token->payerMemberId,
            failedAttempts: $token->failedAttempts,
            sessionHash: $token->sessionHash,
        );
    }
}
