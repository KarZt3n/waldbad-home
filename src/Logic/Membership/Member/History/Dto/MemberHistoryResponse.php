<?php

namespace App\Logic\Membership\Member\History\Dto;

readonly class MemberHistoryResponse
{
    /**
     * @param list<MemberHistoryEntryResponse> $entries neueste zuerst
     */
    public function __construct(public array $entries)
    {
    }
}
