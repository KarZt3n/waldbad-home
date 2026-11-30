<?php

namespace App\Logic\Membership\Member\History\Dto;

use App\Logic\Membership\Member\History\Model\MemberChangeAction;
use App\Logic\Membership\Member\History\Model\MemberChangeActorType;
use App\Logic\Membership\Member\History\Model\MemberChangeKind;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;

readonly class MemberHistoryEntryResponse
{
    /**
     * @param list<MemberFieldChange> $fieldChanges
     */
    public function __construct(
        public string $id,
        public MemberChangeKind $kind,
        public ?MemberChangeAction $action,
        public \DateTimeImmutable $occurredAt,
        public MemberChangeActorType $actorType,
        public ?string $actorDisplayName,
        public array $fieldChanges,
    ) {
    }
}
