<?php

namespace App\Logic\Membership\Member\History;

use App\Logic\Membership\Member\History\Model\MemberChange;

interface MemberChangeProviderInterface
{
    /**
     * @return list<MemberChange> neueste zuerst
     */
    public function findByMemberId(string $memberId): array;
}
