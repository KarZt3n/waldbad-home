<?php

namespace App\Logic\Membership\Member\History\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;

/**
 * Ein unveränderlicher Eintrag in der Änderungshistorie eines Mitglieds: wann, durch wen, über welche
 * Funktion und was.
 */
readonly class MemberChange
{
    /**
     * @param list<MemberFieldChange> $fieldChanges
     */
    public function __construct(
        public string $id,
        public string $memberId,
        public MemberChangeKind $kind,
        public MemberChangeActor $actor,
        public ?MemberChangeAction $action,
        public \DateTimeImmutable $occurredAt,
        public array $fieldChanges,
    ) {
        if ($this->kind === MemberChangeKind::Updated && $this->fieldChanges === []) {
            throw new BusinessRuleViolationException('Eine Änderung ohne geänderte Felder wird nicht protokolliert.');
        }
    }
}
