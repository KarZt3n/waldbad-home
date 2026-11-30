<?php

namespace App\Logic\Membership\Member\UseCase;

use App\Logic\Membership\Member\Dto\MemberResponse;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;

/**
 * Legt nachträglich das erste SEPA-Mandat an (siehe `Member::withFirstMandate()`) — für Mitglieder,
 * die erst später auf SEPA-Lastschrift umgestellt werden. Bei der Neuanlage entsteht es automatisch
 * (siehe `MemberOnboardingOrchestrator`). Erst mit Mandat ist ein Lastschrift-Export möglich.
 */
readonly class CreateMemberMandateUseCase
{
    public function __construct(private MemberManagerInterface $manager)
    {
    }

    public function execute(string $memberId): MemberResponse
    {
        return MemberResponse::fromMember($this->manager->save($this->manager->get($memberId)->withFirstMandate()));
    }
}
