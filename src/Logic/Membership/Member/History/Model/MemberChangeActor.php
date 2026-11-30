<?php

namespace App\Logic\Membership\Member\History\Model;

readonly class MemberChangeActor
{
    public function __construct(
        public MemberChangeActorType $type,
        public ?string $displayName,
    ) {
    }
}
