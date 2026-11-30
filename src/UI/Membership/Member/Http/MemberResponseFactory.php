<?php

namespace App\UI\Membership\Member\Http;

use App\Logic\Membership\Member\Dto\MemberHouseholdResponse;
use App\Logic\Membership\Member\Dto\MemberListEntryResponse;
use App\Logic\Membership\Member\Dto\MemberResponse;
use App\Logic\Membership\Member\Dto\MemberSnapshotResponse;
use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\History\Dto\MemberHistoryEntryResponse;
use App\Logic\Membership\Member\History\Dto\MemberHistoryResponse;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\ContributionCharge;
use App\Logic\Membership\Member\Model\Member;
use App\Logic\Membership\Member\Model\Remark;

readonly class MemberResponseFactory
{
    public function __construct(private MemberManagerInterface $manager)
    {
    }

    /**
     * @param list<MemberListEntryResponse> $entries
     * @return array{items: list<array<string, string|bool|null>>, total: int}
     */
    public function collection(array $entries): array
    {
        return [
            'items' => array_map(static fn (MemberListEntryResponse $entry): array => [
                'id' => $entry->id,
                'memberNumber' => $entry->memberNumber,
                'primaryMemberNumber' => $entry->primaryMemberNumber,
                'lastName' => $entry->lastName,
                'firstName' => $entry->firstName,
                'birthDate' => $entry->birthDate->format('Y-m-d'),
                'street' => $entry->street,
                'city' => $entry->city,
                'leftAt' => $entry->leftAt?->format('Y-m-d'),
                'active' => $entry->active,
            ], $entries),
            'total' => count($entries),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function member(MemberResponse $member): array
    {
        $payerMember = $member->payerMemberId === null ? null : $this->findPayer($member->payerMemberId);

        return [
            'id' => $member->id,
            'memberNumber' => $member->memberNumber,
            'primaryMemberNumber' => $member->primaryMemberNumber,
            'salutation' => $member->salutation->value,
            'lastName' => $member->lastName,
            'firstName' => $member->firstName,
            'birthDate' => $member->birthDate->format('Y-m-d'),
            'street' => $member->street,
            'postalCode' => $member->postalCode,
            'city' => $member->city,
            'email' => $member->email,
            'phone' => $member->phone,
            'emailConsent' => $member->emailConsent,
            'familyRole' => $member->familyRole->value,
            'joinedAt' => $member->joinedAt->format('Y-m-d'),
            'leftAt' => $member->leftAt?->format('Y-m-d'),
            'active' => $member->active,
            'function' => $member->function->value,
            'contributionLiable' => $member->contributionLiable,
            'accountHolder' => $member->accountHolder,
            'iban' => $member->iban,
            'bankName' => $member->bankName,
            'mandateReference' => $member->mandateReference,
            'mandateValidFrom' => $member->mandateValidFrom?->format('Y-m-d'),
            'mandateValidUntil' => $member->mandateValidUntil?->format('Y-m-d'),
            'paymentMethod' => $member->paymentMethod->value,
            'paymentInterval' => $member->paymentInterval->value,
            'paymentDay' => $member->paymentDay->value,
            'payerType' => $member->payerType->value,
            'payerMemberId' => $member->payerMemberId,
            'payerMemberNumber' => $payerMember?->memberNumber,
            'payerDisplayName' => $payerMember === null ? null : sprintf('%s %s (%s)', $payerMember->firstName, $payerMember->lastName, $payerMember->memberNumber),
            'nextBookingMonth' => $member->nextBookingMonth,
            'nextBookingYear' => $member->nextBookingYear,
            'contributionCategory' => $member->contributionCategory?->value,
            'contributionAmountCents' => $member->contributionAmountCents,
            'workAssignmentSurchargeCents' => $member->workAssignmentSurchargeCents,
            'contributionYear' => $member->contributionYear,
            'remarks' => array_map($this->remark(...), $member->remarks),
            'oneTimeCharges' => array_map($this->oneTimeCharge(...), $member->oneTimeCharges),
            'version' => $member->version,
        ];
    }

    /**
     * Zeile für den vollständigen Export: wie `member()` plus Zeitstempel und Soft-Delete.
     *
     * @return array<string, mixed>
     */
    public function exportRow(MemberSnapshotResponse $snapshot): array
    {
        return [
            ...$this->member($snapshot->member),
            'createdAt' => $snapshot->createdAt->format(\DateTimeInterface::ATOM),
            'updatedAt' => $snapshot->updatedAt->format(\DateTimeInterface::ATOM),
            'deletedAt' => $snapshot->deletedAt?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function household(MemberHouseholdResponse $household): array
    {
        return [
            'payer' => $this->summary($household->payer),
            'householdMembers' => array_map($this->summary(...), $household->householdMembers),
            'payerEntries' => array_map($this->summary(...), $household->payerEntries),
            'payerTotalAnnualCents' => $household->payerTotalAnnualCents,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(MemberResponse $member): array
    {
        return [
            'id' => $member->id,
            'memberNumber' => $member->memberNumber,
            'firstName' => $member->firstName,
            'lastName' => $member->lastName,
            'familyRole' => $member->familyRole->value,
            'function' => $member->function->value,
            'birthDate' => $member->birthDate->format('Y-m-d'),
            'contributionCategory' => $member->contributionCategory?->value,
            'contributionAmountCents' => $member->contributionAmountCents,
            'workAssignmentSurchargeCents' => $member->workAssignmentSurchargeCents,
            'contributionYear' => $member->contributionYear,
            'contributionLiable' => $member->contributionLiable,
            'leftAt' => $member->leftAt?->format('Y-m-d'),
            // Beim Löschen prüft das Frontend, ob die übrige Familie noch erreichbar ist.
            'email' => $member->email,
            'phone' => $member->phone,
            // Für die Zahler-Baumdarstellung der Familienzugehörigkeit im Admin-Frontend (siehe
            // `assets/admin/members.js`, `groupHouseholdByPayer`) — dort entscheidet
            // `payerType`/`payerMemberId`, welche Haushaltsmitglieder als eigene Wurzel (Zahler)
            // bzw. als deren eingerückte Kinder dargestellt werden.
            'payerType' => $member->payerType->value,
            'payerMemberId' => $member->payerMemberId,
        ];
    }

    /**
     * @return array{entries: list<array{id: string, kind: string, action: ?string, occurredAt: string, actorType: string, actorDisplayName: ?string, changes: list<array{field: string, oldValue: ?string, newValue: ?string}>}>}
     */
    public function history(MemberHistoryResponse $history): array
    {
        return [
            'entries' => array_map(static fn (MemberHistoryEntryResponse $entry): array => [
                'id' => $entry->id,
                'kind' => $entry->kind->value,
                'action' => $entry->action?->value,
                'occurredAt' => $entry->occurredAt->format(\DateTimeInterface::ATOM),
                'actorType' => $entry->actorType->value,
                'actorDisplayName' => $entry->actorDisplayName,
                'changes' => array_map(static fn (MemberFieldChange $change): array => [
                    'field' => $change->field,
                    'oldValue' => $change->oldValue,
                    'newValue' => $change->newValue,
                ], $entry->fieldChanges),
            ], $history->entries),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function remark(Remark $remark): array
    {
        return [
            'id' => $remark->id,
            'text' => $remark->text,
            'authorDisplayName' => $remark->authorDisplayName,
            'createdAt' => $remark->createdAt->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function oneTimeCharge(ContributionCharge $charge): array
    {
        return [
            'id' => $charge->id,
            'label' => $charge->label,
            'amountCents' => $charge->amountCents,
            'chargedAt' => $charge->chargedAt->format(\DateTimeInterface::ATOM),
        ];
    }

    private function findPayer(string $payerMemberId): ?Member
    {
        try {
            return $this->manager->get($payerMemberId);
        } catch (MemberNotFoundException) {
            return null;
        }
    }
}
