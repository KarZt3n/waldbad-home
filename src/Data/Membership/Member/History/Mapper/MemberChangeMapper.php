<?php

namespace App\Data\Membership\Member\History\Mapper;

use App\Data\Membership\Member\History\Entity\MemberChangeEntity;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\History\Model\MemberChangeAction;
use App\Logic\Membership\Member\History\Model\MemberChangeActor;
use App\Logic\Membership\Member\History\Model\MemberChangeActorType;
use App\Logic\Membership\Member\History\Model\MemberChangeKind;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;

readonly class MemberChangeMapper
{
    public function toModel(MemberChangeEntity $entity): MemberChange
    {
        $fieldChanges = [];
        foreach ($entity->getFieldChanges() as $raw) {
            if (!is_array($raw) || !is_string($raw['field'] ?? null)) {
                continue;
            }
            $fieldChanges[] = new MemberFieldChange($raw['field'], $this->nullableString($raw['old'] ?? null), $this->nullableString($raw['new'] ?? null));
        }

        return new MemberChange(
            id: $entity->getId(),
            memberId: $entity->getMemberId(),
            kind: MemberChangeKind::from($entity->getKind()),
            actor: new MemberChangeActor(MemberChangeActorType::from($entity->getActorType()), $entity->getActorDisplayName()),
            // tryFrom: Ein Eintrag bleibt lesbar, auch wenn eine Funktion später entfällt.
            action: $entity->getAction() === null ? null : MemberChangeAction::tryFrom($entity->getAction()),
            occurredAt: $entity->getOccurredAt(),
            fieldChanges: $fieldChanges,
        );
    }

    public function createEntity(MemberChange $change): MemberChangeEntity
    {
        return new MemberChangeEntity(
            id: $change->id,
            memberId: $change->memberId,
            kind: $change->kind->value,
            action: $change->action?->value,
            actorType: $change->actor->type->value,
            actorDisplayName: $change->actor->displayName === null ? null : mb_substr($change->actor->displayName, 0, 180),
            occurredAt: $change->occurredAt,
            occurredAtMicros: (int) $change->occurredAt->format('Uu'),
            fieldChanges: array_map(
                static fn (MemberFieldChange $fieldChange): array => ['field' => $fieldChange->field, 'old' => $fieldChange->oldValue, 'new' => $fieldChange->newValue],
                $change->fieldChanges,
            ),
        );
    }

    private function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
