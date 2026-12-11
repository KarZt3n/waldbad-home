<?php

namespace App\Logic\Membership\MemberAccess\Manager;

use App\Logic\Membership\MemberAccess\MemberAccessTokenProcessorInterface;
use App\Logic\Membership\MemberAccess\MemberAccessTokenProviderInterface;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;

readonly class MemberAccessTokenManager implements MemberAccessTokenManagerInterface
{
    public function __construct(
        private MemberAccessTokenProviderInterface $provider,
        private MemberAccessTokenProcessorInterface $processor,
    ) {
    }

    public function findByHash(string $tokenHash): ?MemberAccessToken
    {
        return $this->provider->findByHash($tokenHash);
    }

    public function findBySessionHash(string $sessionHash): ?MemberAccessToken
    {
        return $this->provider->findBySessionHash($sessionHash);
    }

    public function save(MemberAccessToken $token): MemberAccessToken
    {
        return $this->processor->save($token);
    }

    public function authenticate(string $id, string $sessionHash, \DateTimeImmutable $expiresAt): bool
    {
        return $this->processor->authenticate($id, $sessionHash, $expiresAt);
    }

    public function delete(string $id): void
    {
        $this->processor->delete($id);
    }

    public function deletePendingForEmail(string $email): void
    {
        $this->processor->deletePendingForEmail($email);
    }

    public function recordFailedAttempt(string $id): void
    {
        $this->processor->recordFailedAttempt($id);
    }

    public function reassignHousehold(string $fromPrimaryMemberNumber, string $toPrimaryMemberNumber): void
    {
        $this->processor->reassignHousehold($fromPrimaryMemberNumber, $toPrimaryMemberNumber);
    }
}
