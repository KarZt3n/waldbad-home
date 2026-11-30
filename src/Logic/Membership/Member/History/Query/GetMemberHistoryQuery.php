<?php

namespace App\Logic\Membership\Member\History\Query;

use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\History\Dto\MemberHistoryEntryResponse;
use App\Logic\Membership\Member\History\Dto\MemberHistoryResponse;
use App\Logic\Membership\Member\History\Manager\MemberChangeManagerInterface;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;

readonly class GetMemberHistoryQuery
{
    public function __construct(
        private MemberManagerInterface $members,
        private MemberChangeManagerInterface $changes,
    ) {
    }

    public function execute(string $memberId): MemberHistoryResponse
    {
        $this->members->get($memberId);
        $changes = $this->changes->findByMemberId($memberId);
        $payerLabels = $this->payerLabels($changes);

        return new MemberHistoryResponse(array_map(
            static fn (MemberChange $change): MemberHistoryEntryResponse => new MemberHistoryEntryResponse(
                id: $change->id,
                kind: $change->kind,
                action: $change->action,
                occurredAt: $change->occurredAt,
                actorType: $change->actor->type,
                actorDisplayName: $change->actor->displayName,
                fieldChanges: array_map(
                    static fn (MemberFieldChange $fieldChange): MemberFieldChange => $fieldChange->field === 'payerMemberId'
                        ? new MemberFieldChange(
                            $fieldChange->field,
                            $fieldChange->oldValue === null ? null : $payerLabels[$fieldChange->oldValue] ?? $fieldChange->oldValue,
                            $fieldChange->newValue === null ? null : $payerLabels[$fieldChange->newValue] ?? $fieldChange->newValue,
                        )
                        : $fieldChange,
                    $change->fieldChanges,
                ),
            ),
            $changes,
        ));
    }

    /**
     * Gespeichert ist die ID des zahlenden Mitglieds; angezeigt wird Nummer und Name, solange es das
     * Mitglied noch gibt.
     *
     * @param list<MemberChange> $changes
     *
     * @return array<string, string>
     */
    private function payerLabels(array $changes): array
    {
        $ids = [];
        foreach ($changes as $change) {
            foreach ($change->fieldChanges as $fieldChange) {
                if ($fieldChange->field === 'payerMemberId') {
                    $ids[] = $fieldChange->oldValue;
                    $ids[] = $fieldChange->newValue;
                }
            }
        }
        $labels = [];
        foreach (array_unique(array_filter($ids, static fn (?string $id): bool => $id !== null)) as $id) {
            try {
                $payer = $this->members->get($id);
                $labels[$id] = sprintf('%s %s (%s)', $payer->firstName, $payer->lastName, $payer->memberNumber);
            } catch (MemberNotFoundException) {
                // gelöschtes Mitglied: die gespeicherte ID bleibt stehen
            }
        }

        return $labels;
    }
}
