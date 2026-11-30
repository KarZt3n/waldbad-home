<?php

namespace App\Logic\Membership\Member\History\Manager;

use App\Logic\Membership\Member\History\MemberChangeProviderInterface;

readonly class MemberChangeManager implements MemberChangeManagerInterface
{
    public function __construct(private MemberChangeProviderInterface $provider)
    {
    }

    public function findByMemberId(string $memberId): array
    {
        return $this->provider->findByMemberId($memberId);
    }
}
