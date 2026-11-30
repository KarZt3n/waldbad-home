<?php

namespace App\Logic\Membership\DirectDebit\Service;

use App\Logic\Common\Iban;
use App\Logic\Membership\ContributionRate\Manager\ContributionRateManagerInterface;
use App\Logic\Membership\ContributionRate\Model\ContributionCategory;
use App\Logic\Membership\DirectDebit\Manager\DirectDebitCreditorManagerInterface;
use App\Logic\Membership\DirectDebit\Manager\DirectDebitRecordManagerInterface;
use App\Logic\Membership\DirectDebit\Model\DirectDebitCreditor;
use App\Logic\Membership\DirectDebit\Model\DirectDebitObstacle;
use App\Logic\Membership\DirectDebit\Model\DirectDebitObstacleKind;
use App\Logic\Membership\DirectDebit\Model\DirectDebitRecord;
use App\Logic\Membership\DirectDebit\Model\DirectDebitPosition;
use App\Logic\Membership\DirectDebit\Model\DirectDebitPositionKind;
use App\Logic\Membership\DirectDebit\Model\PayerDirectDebitDraft;
use App\Logic\Membership\DirectDebit\Model\SequenceType;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\Member;
use App\Logic\Membership\Member\Model\PayerType;
use App\Logic\Membership\Member\Model\PaymentMethod;

/**
 * Stellt die Lastschrift eines Zahlers zusammen: derselbe Personenkreis wie in der
 * „Gesamtberechnung für den Zahler“ (`GetMemberHouseholdQuery`) — der Zahler selbst, sofern
 * Selbstzahler, plus alle Mitglieder, deren Beitrag er trägt. Je Person werden der gespeicherte
 * Beitrag und Arbeitseinsatz-Zuschlag sowie deren einmalige Gebühren (z. B. Beitrittsgebühr) als
 * wählbare Positionen angeboten; Ausgetretene und Beitragsbefreite entfallen wie dort. Ist der
 * Zahler selbst ausgetreten, zahlt aber noch für aktive Mitglieder (z. B. ein Elternteil für die
 * Kinder), wird für diese weiter über sein Konto eingezogen — das Mandat hängt am Kontoinhaber,
 * nicht an der Mitgliedschaft. Das wird als Hinweis angezeigt; sein eigener Beitrag entfällt.
 *
 * Anhand der Lastschrift-Historie des Zahlers: Ist er im laufenden Jahr eingetreten und wurde für
 * dieses Jahr noch nichts eingezogen, ist es die Lastschrift für das Eintrittsjahr (sofort fällig).
 * Sonst gilt die „Nächste Buchung“. Erstlastschrift (FRST) wird vorgeschlagen, wenn das Mandat noch
 * nie über die App eingezogen wurde und im laufenden Jahr unterschrieben ist (Neumitglied oder neues
 * Mandat, siehe `CreateMemberMandateUseCase`) — aus Sage übernommene Mandate wurden dort bereits
 * genutzt und laufen als Folgelastschrift (RCUR) weiter.
 *
 * Mitgliedsbeiträge, Arbeitseinsatz-Pauschale und Einmalgebühren werden getrennt exportiert
 * (`DirectDebitPositionKind`); jeder Entwurf enthält nur die Positionen einer Art:
 *
 * - Beiträge: wie oben beschrieben, auf das Zahlintervall umgelegt (z. B. ein Viertel des
 *   Jahresbetrags bei vierteljährlicher Zahlung); nur dieser Export rückt die „Nächste Buchung“ vor.
 * - Arbeitseinsatz-Pauschale: einmal je Kalenderjahr in voller Höhe, fällig zum nächsten Zahltag —
 *   unabhängig von der „Nächsten Buchung“, die ein vorheriger Beitragsexport schon vorgerückt hat.
 * - Einmalgebühren: alle noch nicht eingezogenen Gebühren, fällig zum nächsten Zahltag. Nach dem
 *   Export gelten sie als eingezogen (siehe `DirectDebitBookkeeper`).
 *
 * „Jahr bereits exportiert“ und Eintrittsjahr beziehen sich nur auf die Historie derselben Art
 * (`DirectDebitRecord::covers()`); ob das Mandat schon genutzt wurde (FRST/RCUR), auf alle Exporte.
 */
readonly class PayerDirectDebitPlanner
{
    private const int MANDATE_LAPSE_MONTHS = 36;

    public function __construct(
        private MemberManagerInterface $members,
        private ContributionRateManagerInterface $rates,
        private DirectDebitCreditorManagerInterface $creditors,
        private DirectDebitRecordManagerInterface $records,
    ) {
    }

    public function plan(string $memberId, \DateTimeImmutable $now, DirectDebitPositionKind $kind = DirectDebitPositionKind::Contribution): PayerDirectDebitDraft
    {
        $member = $this->members->get($memberId);
        $payer = $member->payerType === PayerType::OtherMember && $member->payerMemberId !== null
            ? $this->members->get($member->payerMemberId)
            : $member;

        return $this->planPayer(
            $payer,
            $this->members->findByPayerMemberId($payer->id),
            $now,
            $this->creditors->get(),
            $this->records->findByPayerMemberId($payer->id),
            fn (ContributionCategory $category): ?string => $this->rates->findByCategory($category)?->label,
            $payer->payerType === PayerType::OtherMember && $payer->payerMemberId === null,
            $kind,
            $kind === DirectDebitPositionKind::OneTimeCharge ? $this->records->findCollectedChargeIds() : [],
        );
    }

    /**
     * Dieselbe Planung wie `plan()` für jeden Zahler des Vereins — für die Lastschrift-Übersicht und
     * den Sammelexport. Mitglieder, Beitragssätze, Gläubigerdaten und Lastschrift-Historie werden
     * dafür nur einmal geladen statt je Zahler. Zahler ist jedes Mitglied, das selbst zahlt oder für
     * das ein anderes Mitglied als Zahler eingetragen ist; Zahler ohne abbuchbare Positionen
     * (z. B. vollständig ausgetretene oder beitragsbefreite Haushalte) liefern eine leere
     * Positionsliste.
     *
     * @return list<PayerDirectDebitDraft>
     */
    public function planAll(\DateTimeImmutable $now, DirectDebitPositionKind $kind = DirectDebitPositionKind::Contribution): array
    {
        $allMembers = $this->members->search(null);
        $membersById = [];
        $paidByPayerId = [];
        foreach ($allMembers as $member) {
            $membersById[$member->id] = $member;
            if ($member->payerType === PayerType::OtherMember && $member->payerMemberId !== null) {
                $paidByPayerId[$member->payerMemberId][] = $member;
            }
        }
        $rateLabels = [];
        foreach ($this->rates->list() as $rate) {
            if ($rate->category !== null) {
                $rateLabels[$rate->category->value] ??= $rate->label;
            }
        }
        $recordsByPayerId = [];
        foreach ($this->records->findAll() as $record) {
            $recordsByPayerId[$record->payerMemberId][] = $record;
        }
        $creditor = $this->creditors->get();
        $collectedChargeIds = $kind === DirectDebitPositionKind::OneTimeCharge ? $this->records->findCollectedChargeIds() : [];

        $drafts = [];
        foreach ($allMembers as $member) {
            $withoutPayer = $member->payerType === PayerType::OtherMember
                && ($member->payerMemberId === null || !isset($membersById[$member->payerMemberId]));
            if ($member->payerType !== PayerType::SelfPayer && !$withoutPayer && !isset($paidByPayerId[$member->id])) {
                continue;
            }
            $draft = $this->planPayer(
                $member,
                $paidByPayerId[$member->id] ?? [],
                $now,
                $creditor,
                $recordsByPayerId[$member->id] ?? [],
                static fn (ContributionCategory $category): ?string => $rateLabels[$category->value] ?? null,
                $withoutPayer,
                $kind,
                $collectedChargeIds,
            );
            // Ein ausgetretener Zahler ohne weitere aktive Mitglieder ist kein Zahler mehr — er taucht
            // gar nicht auf. Zahlt er noch für aktive Mitglieder, wird für diese weiter eingezogen.
            if ($member->hasLeft($now) && $draft->positions === []) {
                continue;
            }
            $drafts[] = $draft;
        }

        return $drafts;
    }

    /**
     * @param list<Member>                             $paidByPayer
     * @param list<DirectDebitRecord>                  $records     neueste zuerst
     * @param callable(ContributionCategory): ?string $rateLabel
     * @param bool                                     $withoutPayer Mitglied zahlt laut Zahlungsdaten nicht
     *                                                               selbst, hat aber keinen (existierenden)
     *                                                               Zahler — es würde sonst stillschweigend
     *                                                               nie eingezogen und wird deshalb als
     *                                                               eigener, blockierter Zahler geführt.
     * @param list<string>                             $collectedChargeIds bereits eingezogene Einmalgebühren
     */
    private function planPayer(
        Member $payer,
        array $paidByPayer,
        \DateTimeImmutable $now,
        DirectDebitCreditor $creditor,
        array $records,
        callable $rateLabel,
        bool $withoutPayer,
        DirectDebitPositionKind $kind,
        array $collectedChargeIds,
    ): PayerDirectDebitDraft {
        // Zahler zuoberst, darunter die übrigen vom ältesten zum jüngsten.
        usort($paidByPayer, static fn (Member $left, Member $right): int => $left->birthDate <=> $right->birthDate);
        $entries = $payer->payerType === PayerType::SelfPayer || $withoutPayer ? [$payer, ...$paidByPayer] : $paidByPayer;

        $year = (int) $now->format('Y');
        $kindRecords = array_values(array_filter($records, static fn (DirectDebitRecord $record): bool => $record->covers($kind)));
        $mandateUsed = $this->hasRecordFor($records, static fn (DirectDebitRecord $record): bool => $record->mandateReference === $payer->mandateReference);
        if ($kind === DirectDebitPositionKind::Contribution) {
            $joinedThisYear = (int) $payer->joinedAt->format('Y') === $year;
            $joiningYearDebit = $joinedThisYear && !$this->hasRecordFor($kindRecords, static fn (DirectDebitRecord $record): bool => $record->contributionYear === $year);
            $contributionYear = $joiningYearDebit ? $year : $this->contributionYear($payer, $kindRecords, $year);
            $collectionDate = $joiningYearDebit ? $this->nextPaymentDay($payer, $now) : $this->defaultCollectionDate($payer, $contributionYear, $now);
        } else {
            $joiningYearDebit = false;
            $contributionYear = $year;
            $collectionDate = $this->nextPaymentDay($payer, $now);
        }
        // Beiträge gelten für das Beitragsjahr: Wer zu dessen Beginn ausgetreten ist (z. B. zum 31.12.
        // des Vorjahres), wird nicht abgerechnet — auch wenn der Export noch im Vorjahr läuft.
        $chargedAt = $kind === DirectDebitPositionKind::Contribution
            ? max($now, $now->setDate($contributionYear, 1, 1)->setTime(0, 0))
            : $now;

        $warnings = [];
        $positions = [];
        $charged = [];
        foreach ($entries as $entry) {
            if ($entry->hasLeft($chargedAt) || !$entry->contributionLiable) {
                continue;
            }
            $charged[] = $entry;
            if ($entry->contributionCategory === null && $kind !== DirectDebitPositionKind::OneTimeCharge) {
                $warnings[] = sprintf('Für %s ist noch kein Beitrag berechnet.', $this->memberName($entry));
            }
            $positions = [...$positions, ...$this->positionsFor($entry, $payer, $rateLabel, $kind, $collectedChargeIds)];
        }
        if ($payer->hasLeft($chargedAt) && $payer->leftAt !== null && $positions !== []) {
            $warnings[] = sprintf(
                'Der Zahler ist zum %s ausgetreten – es wird weiter über sein Konto für %s eingezogen.',
                $payer->leftAt->format('d.m.Y'),
                implode(', ', array_values(array_unique(array_map(static fn (DirectDebitPosition $position): string => $position->memberName, $positions)))),
            );
        }

        $mandateSignedOn = $payer->mandateValidFrom ?? $payer->joinedAt;
        $mandateLapsesOn = $this->mandateLapsesOn($payer, $records);
        if ($payer->mandateValidFrom === null) {
            $warnings[] = sprintf('Kein Mandatsdatum hinterlegt – es wird das Eintrittsdatum %s verwendet.', $payer->joinedAt->format('d.m.Y'));
        }

        $contributionBlockers = $kind === DirectDebitPositionKind::Contribution
            ? $this->contributionNotCalculatedBlockers($charged, $contributionYear)
            : [];
        $alreadyCollected = false;
        $collectedRecord = null;
        // Einmalgebühren werden je Gebühr als eingezogen vermerkt, nicht über das Beitragsjahr.
        foreach ($kind === DirectDebitPositionKind::OneTimeCharge ? [] : $kindRecords as $record) {
            if ($record->contributionYear === $contributionYear) {
                $alreadyCollected = true;
                $collectedRecord = $record;
                $warnings[] = $record->isLegacyImport()
                    ? sprintf('Für %d wurde laut Sage-Übernahme bereits eingezogen.', $contributionYear)
                    : sprintf('Für %d wurde bereits am %s eine Lastschrift über %s exportiert.', $contributionYear, $record->exportedAt->format('d.m.Y'), number_format($record->amountCents / 100, 2, ',', '.').' €');
                break;
            }
        }
        $remittanceSuffix = match ($kind) {
            DirectDebitPositionKind::Contribution => 'Mitgliedsbeitrag',
            DirectDebitPositionKind::WorkAssignmentSurcharge => 'Arbeitseinsatz',
            DirectDebitPositionKind::OneTimeCharge => 'Einmalgebühren',
        };

        return new PayerDirectDebitDraft(
            payer: $payer,
            debtorName: $payer->accountHolder ?? $this->memberName($payer),
            mandateSignedOn: $mandateSignedOn,
            creditor: $creditor,
            positions: $positions,
            blockers: [...$this->blockers($payer, $creditor->isComplete(), $now, $withoutPayer, $mandateLapsesOn, $collectionDate), ...$contributionBlockers],
            warnings: $warnings,
            defaultCollectionDate: $collectionDate,
            // Mandatsreferenz, Gläubiger-ID, Zahlungsempfänger und Art der Lastschrift.
            defaultRemittanceInformation: implode(' ', array_filter(
                [$payer->mandateReference, $creditor->creditorId, $creditor->name, $remittanceSuffix],
                static fn (?string $part): bool => $part !== null && trim($part) !== '',
            )),
            defaultSequenceType: !$mandateUsed && (int) $mandateSignedOn->format('Y') >= $year ? SequenceType::First : SequenceType::Recurring,
            contributionYear: $contributionYear,
            joiningYearDebit: $joiningYearDebit,
            lastRecord: $kindRecords[0] ?? null,
            alreadyCollected: $alreadyCollected,
            collectedRecord: $collectedRecord,
            kind: $kind,
            inactive: $entries !== [] && array_all($entries, static fn (Member $entry): bool => $entry->hasLeft($chargedAt)),
            mandateLapsesOn: $mandateLapsesOn,
        );
    }

    /**
     * Nach dem SEPA-Regelwerk verfällt ein Mandat, wenn 36 Monate lang keine Lastschrift darauf
     * eingereicht wurde. Maßgeblich ist die letzte Fälligkeit mit dieser Mandatsreferenz in der
     * Lastschrift-Historie (auch die Sage-Übernahme). Ohne Eintrag ist unbekannt, ob und wann das
     * Mandat außerhalb dieser Verwaltung zuletzt genutzt wurde — dann wird nichts angenommen.
     *
     * @param list<DirectDebitRecord> $records
     */
    private function mandateLapsesOn(Member $payer, array $records): ?\DateTimeImmutable
    {
        $lastUse = null;
        foreach ($records as $record) {
            if ($record->mandateReference === $payer->mandateReference && ($lastUse === null || $record->collectionDate > $lastUse)) {
                $lastUse = $record->collectionDate;
            }
        }

        return $lastUse?->setTime(0, 0)->modify(sprintf('+%d months', self::MANDATE_LAPSE_MONTHS));
    }

    /**
     * @param list<DirectDebitRecord>          $records
     * @param callable(DirectDebitRecord): bool $matches
     */
    private function hasRecordFor(array $records, callable $matches): bool
    {
        foreach ($records as $record) {
            if ($matches($record)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(ContributionCategory): ?string $rateLabel
     * @param list<string>                             $collectedChargeIds
     *
     * @return list<DirectDebitPosition>
     */
    private function positionsFor(Member $entry, Member $payer, callable $rateLabel, DirectDebitPositionKind $kind, array $collectedChargeIds): array
    {
        $occurrences = $payer->paymentInterval->occurrencesPerYear();
        $positions = [];
        if ($kind === DirectDebitPositionKind::Contribution && $entry->contributionCategory !== null && ($entry->contributionAmountCents ?? 0) > 0) {
            $annual = $entry->contributionAmountCents ?? 0;
            $positions[] = new DirectDebitPosition(
                id: $entry->id.':contribution',
                memberId: $entry->id,
                memberNumber: $entry->memberNumber,
                memberName: $this->memberName($entry),
                kind: DirectDebitPositionKind::Contribution,
                label: $rateLabel($entry->contributionCategory) ?? 'Mitgliedsbeitrag',
                amountCents: (int) round($annual / $occurrences),
                annualAmountCents: $annual,
                selectedByDefault: true,
            );
        }
        // Die Pauschale wird einmal im Jahr in voller Höhe eingezogen, unabhängig vom Zahlintervall.
        if ($kind === DirectDebitPositionKind::WorkAssignmentSurcharge && ($entry->workAssignmentSurchargeCents ?? 0) > 0) {
            $annual = $entry->workAssignmentSurchargeCents ?? 0;
            $positions[] = new DirectDebitPosition(
                id: $entry->id.':work_assignment_surcharge',
                memberId: $entry->id,
                memberNumber: $entry->memberNumber,
                memberName: $this->memberName($entry),
                kind: DirectDebitPositionKind::WorkAssignmentSurcharge,
                label: 'Arbeitseinsatz-Pauschale',
                amountCents: $annual,
                annualAmountCents: $annual,
                selectedByDefault: true,
            );
        }
        foreach ($kind === DirectDebitPositionKind::OneTimeCharge ? $entry->oneTimeCharges : [] as $charge) {
            if ($charge->amountCents <= 0 || in_array($charge->id, $collectedChargeIds, true)) {
                continue;
            }
            $positions[] = new DirectDebitPosition(
                id: $entry->id.':charge:'.$charge->id,
                memberId: $entry->id,
                memberNumber: $entry->memberNumber,
                memberName: $this->memberName($entry),
                kind: DirectDebitPositionKind::OneTimeCharge,
                label: sprintf('%s (berechnet am %s)', $charge->label, $charge->chargedAt->format('d.m.Y')),
                amountCents: $charge->amountCents,
                annualAmountCents: null,
                selectedByDefault: true,
                chargeId: $charge->id,
            );
        }

        return $positions;
    }

    /**
     * @return list<DirectDebitObstacle>
     */
    private function blockers(Member $payer, bool $creditorComplete, \DateTimeImmutable $now, bool $withoutPayer, ?\DateTimeImmutable $mandateLapsesOn, \DateTimeImmutable $collectionDate): array
    {
        $blockers = [];
        if ($withoutPayer) {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::MissingPayer, 'Das Mitglied zahlt laut Zahlungsdaten nicht selbst, es ist aber kein zahlendes Mitglied hinterlegt.');
        }
        if (!$creditorComplete) {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::IncompleteCreditor, 'Die SEPA-Gläubigerdaten des Vereins sind nicht vollständig (Mitgliederverwaltung → Beitragssätze → SEPA-Gläubigerdaten).');
        }
        // Bankverbindung und Mandat sind nur bei SEPA-Lastschrift relevant — bei einer anderen
        // Zahlart ist das der einzige Grund, statt zusätzlich fehlende IBAN/Mandat zu melden.
        if ($payer->paymentMethod !== PaymentMethod::SepaDirectDebit) {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::OtherPaymentMethod, 'Die Zahlart des Zahlers ist nicht SEPA-Lastschrift.');

            return $blockers;
        }
        if (Iban::isMissingOrPlaceholder($payer->iban)) {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::MissingBankAccount, 'Für den Zahler ist keine echte Bankverbindung hinterlegt.');
        }
        if ($payer->mandateReference === null || trim($payer->mandateReference) === '') {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::MissingMandate, 'Für den Zahler ist noch kein SEPA-Mandat erzeugt (Mitglied → Beitragsdaten → Kontodaten → „Mandat erzeugen“).');
        }
        if ($payer->mandateValidUntil !== null && $payer->mandateValidUntil->format('Y-m-d') < $now->format('Y-m-d')) {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::ExpiredMandate, sprintf('Das SEPA-Mandat des Zahlers ist abgelaufen (gültig bis %s).', $payer->mandateValidUntil->format('d.m.Y')));
        } elseif ($mandateLapsesOn !== null && $mandateLapsesOn->format('Y-m-d') <= $collectionDate->format('Y-m-d')) {
            $blockers[] = new DirectDebitObstacle(DirectDebitObstacleKind::ExpiredMandate, sprintf(
                'Das SEPA-Mandat des Zahlers ist verfallen: Die letzte Lastschrift darauf war am %s fällig, nach %d Monaten ohne Nutzung (%s) gilt es nicht mehr. Bitte ein neues Mandat einholen und mit neuer Mandatsreferenz und Unterschriftsdatum hinterlegen (Mitglied → Beitragsdaten → Kontodaten).',
                $mandateLapsesOn->modify(sprintf('-%d months', self::MANDATE_LAPSE_MONTHS))->format('d.m.Y'),
                self::MANDATE_LAPSE_MONTHS,
                $mandateLapsesOn->format('d.m.Y'),
            ));
        }

        return $blockers;
    }

    /**
     * Beiträge werden im März des Beitragsjahres eingezogen, am Zahltag des Zahlers (01. bzw. 15.) —
     * unabhängig vom Monat der „Nächsten Buchung“. Liegt dieser Termin weniger als zwei Tage in der
     * Zukunft (verspäteter Export), gilt der nächste Zahltag. Fällt das Datum aufs Wochenende, gilt
     * der darauffolgende Montag.
     */
    private function defaultCollectionDate(Member $payer, int $contributionYear, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $candidate = $now->setTime(0, 0)->setDate($contributionYear, 3, $payer->paymentDay->dayOfMonth());

        return $candidate < $now->setTime(0, 0)->modify('+2 days') ? $this->nextPaymentDay($payer, $now) : $this->skipWeekend($candidate);
    }

    /**
     * Beitragsjahr laut „Nächster Buchung“. Eine zurückliegende (z. B. aus der Sage-Übernahme) wird
     * nicht nachträglich abgebucht: Dann gilt das erste Jahr ab dem laufenden, das noch nicht
     * eingezogen ist.
     *
     * @param list<DirectDebitRecord> $kindRecords
     */
    private function contributionYear(Member $payer, array $kindRecords, int $year): int
    {
        if ($payer->nextBookingYear !== null && $payer->nextBookingYear >= $year) {
            return $payer->nextBookingYear;
        }
        $contributionYear = $year;
        foreach ($kindRecords as $record) {
            $contributionYear = max($contributionYear, $record->contributionYear + 1);
        }

        return $contributionYear;
    }

    /** Nächster Zahltag des Zahlers mit mindestens zwei Tagen Vorlauf. */
    private function nextPaymentDay(Member $payer, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $earliest = $now->setTime(0, 0)->modify('+2 days');
        $candidate = $earliest->setDate((int) $earliest->format('Y'), (int) $earliest->format('n'), $payer->paymentDay->dayOfMonth());
        if ($candidate < $earliest) {
            $candidate = $candidate->modify('+1 month');
        }

        return $this->skipWeekend($candidate);
    }

    private function skipWeekend(\DateTimeImmutable $date): \DateTimeImmutable
    {
        $weekday = (int) $date->format('N');

        return $weekday >= 6 ? $date->modify(sprintf('+%d days', 8 - $weekday)) : $date;
    }

    /**
     * Ein Beitragsjahr wird erst abgebucht, wenn der Beitrag aller abgerechneten Mitglieder für genau
     * dieses Jahr berechnet ist — nach dem Export für 2026 also erst nach „Beiträge neu berechnen“
     * für 2027 (Alter zum 31.12., Familienrollen und Beitragssätze können sich ändern).
     *
     * @param list<Member> $charged
     *
     * @return list<DirectDebitObstacle>
     */
    private function contributionNotCalculatedBlockers(array $charged, int $contributionYear): array
    {
        $outdated = array_values(array_filter(
            $charged,
            static fn (Member $member): bool => $member->contributionCategory !== null && $member->contributionYear !== $contributionYear,
        ));
        if ($outdated === []) {
            return [];
        }

        return [new DirectDebitObstacle(DirectDebitObstacleKind::ContributionNotCalculated, sprintf(
            'Der Beitrag für %d ist noch nicht berechnet (%s). Zuerst unter Mitglieder „Beiträge neu berechnen“ für %d ausführen.',
            $contributionYear,
            implode(', ', array_map(
                fn (Member $member): string => sprintf('%s: %s', $this->memberName($member), $member->contributionYear === null ? 'ohne Jahr' : 'für '.$member->contributionYear),
                $outdated,
            )),
            $contributionYear,
        ))];
    }

    private function memberName(Member $member): string
    {
        return $member->firstName.' '.$member->lastName;
    }
}
