<?php

namespace App\Logic\Membership\Member\History\Mapping;

use App\Logic\Common\ClockInterface;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\Membership\Member\History\MemberChangeOriginResolverInterface;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\History\Model\MemberChangeKind;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\History\Service\MemberChangeDetector;
use App\Logic\Membership\Member\Model\Member;

readonly class MemberChangeFactory
{
    public function __construct(
        private MemberChangeDetector $detector,
        private MemberChangeOriginResolverInterface $originResolver,
        private ClockInterface $clock,
        private IdentifierGeneratorInterface $identifierGenerator,
    ) {
    }

    public function created(Member $member): MemberChange
    {
        return $this->change($member->id, MemberChangeKind::Created, []);
    }

    /**
     * Null, wenn sich kein protokolliertes Feld geändert hat (z. B. nur eine neue Bemerkung oder eine
     * Neuberechnung mit unverändertem Ergebnis).
     */
    public function updated(Member $before, Member $after): ?MemberChange
    {
        $fieldChanges = $this->detector->detect($before, $after);

        return $fieldChanges === [] ? null : $this->change($after->id, MemberChangeKind::Updated, $fieldChanges);
    }

    public function deleted(string $memberId): MemberChange
    {
        return $this->change($memberId, MemberChangeKind::Deleted, []);
    }

    /**
     * Gibt es das Mitglied (nicht gelöscht) noch, werden die überschriebenen Felder festgehalten.
     */
    public function restored(?Member $before, Member $after): MemberChange
    {
        return $this->change(
            $after->id,
            MemberChangeKind::Restored,
            $before === null ? [] : $this->detector->detect($before, $after),
        );
    }

    /**
     * @param list<MemberFieldChange> $fieldChanges
     */
    private function change(string $memberId, MemberChangeKind $kind, array $fieldChanges): MemberChange
    {
        $origin = $this->originResolver->current();

        return new MemberChange(
            id: $this->identifierGenerator->generate(),
            memberId: $memberId,
            kind: $kind,
            actor: $origin->actor,
            action: $origin->action,
            occurredAt: $this->clock->now(),
            fieldChanges: $fieldChanges,
        );
    }
}
