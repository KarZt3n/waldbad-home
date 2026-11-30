<?php

namespace App\Logic\Membership\Member\History\Service;

use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\Model\ContributionCharge;
use App\Logic\Membership\Member\Model\Member;

/**
 * Vergleicht zwei Stände eines Mitglieds feldweise. Bemerkungen bleiben außen vor: Sie sind selbst
 * schon eine Historie mit Zeitpunkt und Verfasser. Version und technische Zeitstempel zählen nicht
 * als fachliche Änderung.
 */
readonly class MemberChangeDetector
{
    /**
     * @return list<MemberFieldChange>
     */
    public function detect(Member $before, Member $after): array
    {
        $changes = [];
        $old = $this->fieldValues($before);
        foreach ($this->fieldValues($after) as $field => $newValue) {
            if ($old[$field] !== $newValue) {
                $changes[] = new MemberFieldChange($field, $old[$field], $newValue);
            }
        }

        return [...$changes, ...$this->chargeChanges($before->oneTimeCharges, $after->oneTimeCharges)];
    }

    /**
     * @return array<string, ?string>
     */
    private function fieldValues(Member $member): array
    {
        return [
            'memberNumber' => $member->memberNumber,
            'primaryMemberNumber' => $member->primaryMemberNumber,
            'salutation' => $member->salutation->value,
            'firstName' => $member->firstName,
            'lastName' => $member->lastName,
            'birthDate' => $this->date($member->birthDate),
            'familyRole' => $member->familyRole->value,
            'street' => $member->street,
            'postalCode' => $member->postalCode,
            'city' => $member->city,
            'email' => $member->email,
            'phone' => $member->phone,
            'emailConsent' => $this->bool($member->emailConsent),
            'function' => $member->function->value,
            'joinedAt' => $this->date($member->joinedAt),
            'leftAt' => $this->date($member->leftAt),
            'contributionLiable' => $this->bool($member->contributionLiable),
            'payerType' => $member->payerType->value,
            'payerMemberId' => $member->payerMemberId,
            'paymentMethod' => $member->paymentMethod->value,
            'paymentInterval' => $member->paymentInterval->value,
            'paymentDay' => $member->paymentDay->value,
            'nextBookingMonth' => $this->int($member->nextBookingMonth),
            'nextBookingYear' => $this->int($member->nextBookingYear),
            'accountHolder' => $member->accountHolder,
            'iban' => $member->iban,
            'bankName' => $member->bankName,
            'mandateReference' => $member->mandateReference,
            'mandateValidFrom' => $this->date($member->mandateValidFrom),
            'mandateValidUntil' => $this->date($member->mandateValidUntil),
            'contributionYear' => $this->int($member->contributionYear),
            'contributionCategory' => $member->contributionCategory?->value,
            'contributionAmountCents' => $this->int($member->contributionAmountCents),
            'workAssignmentSurchargeCents' => $this->int($member->workAssignmentSurchargeCents),
        ];
    }

    /**
     * Einmalgebühren werden nur hinzugefügt oder (z. B. bei einer Wiederherstellung) entfernt, nie
     * verändert — je hinzugekommener bzw. entfallener Gebühr ein Eintrag.
     *
     * @param list<ContributionCharge> $before
     * @param list<ContributionCharge> $after
     *
     * @return list<MemberFieldChange>
     */
    private function chargeChanges(array $before, array $after): array
    {
        $beforeIds = array_map(static fn (ContributionCharge $charge): string => $charge->id, $before);
        $afterIds = array_map(static fn (ContributionCharge $charge): string => $charge->id, $after);
        $changes = [];
        foreach ($before as $charge) {
            if (!in_array($charge->id, $afterIds, true)) {
                $changes[] = new MemberFieldChange('oneTimeCharges', $this->charge($charge), null);
            }
        }
        foreach ($after as $charge) {
            if (!in_array($charge->id, $beforeIds, true)) {
                $changes[] = new MemberFieldChange('oneTimeCharges', null, $this->charge($charge));
            }
        }

        return $changes;
    }

    private function charge(ContributionCharge $charge): string
    {
        return sprintf('%s (%s €, %s)', $charge->label, number_format($charge->amountCents / 100, 2, ',', '.'), $charge->chargedAt->format('d.m.Y'));
    }

    private function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d');
    }

    private function bool(bool $value): string
    {
        return $value ? 'true' : 'false';
    }

    private function int(?int $value): ?string
    {
        return $value === null ? null : (string) $value;
    }
}
