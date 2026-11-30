<?php

namespace App\Logic\Membership\DirectDebit\Model;

use App\Logic\Membership\Member\Model\Member;

/**
 * Alles, was für die Lastschrift eines Zahlers ermittelt wurde, bevor die Redaktion Positionen,
 * Fälligkeitsdatum und Verwendungszweck festlegt (siehe `PayerDirectDebitPlanner`). `$blockers`
 * verhindern den Export, `$warnings` sind nur Hinweise.
 *
 * `$joiningYearDebit`: Lastschrift für das Eintrittsjahr eines im laufenden Jahr eingetretenen
 * Zahlers, für das noch nichts eingezogen wurde — sie wird sofort fällig und rückt die „Nächste
 * Buchung“ nicht vor. `$contributionYear` ist das Beitragsjahr, für das abgebucht wird.
 * `$alreadyCollected`: für `$contributionYear` gibt es bereits einen Eintrag in der
 * Lastschrift-Historie (Export über die App oder Sage-Übernahme), nämlich `$collectedRecord`. `$kind`: welche Art von Positionen
 * dieser Entwurf abbucht (Beiträge, Arbeitseinsatz-Pauschale oder Einmalgebühren). `$inactive`: alle
 * Mitglieder des Zahlers sind zum Abrechnungszeitpunkt (bei Beiträgen: Beginn des Beitragsjahres)
 * ausgetreten — es ist nichts abzubuchen, weil niemand mehr Mitglied ist. `$mandateLapsesOn`: an
 * diesem Tag verfällt das Mandat, wenn bis dahin nicht darauf eingezogen wird (36 Monate nach der
 * letzten Lastschrift); `null`, wenn es in der Historie noch nicht genutzt wurde.
 */
readonly class PayerDirectDebitDraft
{
    /**
     * @param list<DirectDebitPosition> $positions
     * @param list<DirectDebitObstacle>  $blockers
     * @param list<string>               $warnings
     */
    public function __construct(
        public Member $payer,
        public string $debtorName,
        public \DateTimeImmutable $mandateSignedOn,
        public DirectDebitCreditor $creditor,
        public array $positions,
        public array $blockers,
        public array $warnings,
        public \DateTimeImmutable $defaultCollectionDate,
        public string $defaultRemittanceInformation,
        public SequenceType $defaultSequenceType,
        public int $contributionYear,
        public bool $joiningYearDebit,
        public ?DirectDebitRecord $lastRecord,
        public bool $alreadyCollected = false,
        public DirectDebitPositionKind $kind = DirectDebitPositionKind::Contribution,
        public ?DirectDebitRecord $collectedRecord = null,
        public bool $inactive = false,
        public ?\DateTimeImmutable $mandateLapsesOn = null,
    ) {
    }

    /** Summe der vorausgewählten Positionen — der Betrag, den ein Export mit den Vorgaben abbucht. */
    public function defaultAmountCents(): int
    {
        return array_sum(array_map(
            static fn (DirectDebitPosition $position): int => $position->selectedByDefault ? $position->amountCents : 0,
            $this->positions,
        ));
    }

    /** @return list<string> die in der Vorschau vorausgewählten Positionen (`DirectDebitPosition::$id`) */
    public function defaultPositionIds(): array
    {
        return array_values(array_map(
            static fn (DirectDebitPosition $position): string => $position->id,
            array_filter($this->positions, static fn (DirectDebitPosition $position): bool => $position->selectedByDefault),
        ));
    }

    /**
     * Gründe, warum dieser Zahler nicht ohne Einzelprüfung im Sammelexport mit den Vorgaben
     * abgebucht werden kann: die Hinderungsgründe (`$blockers`), ein bereits abgebuchtes
     * Beitragsjahr (würde doppelt eingezogen) sowie ein für die Bank ungültiger Verwendungszweck.
     *
     * @return list<DirectDebitObstacle>
     */
    public function bulkExportObstacles(): array
    {
        $obstacles = $this->blockers;
        if ($this->alreadyCollected) {
            $obstacles[] = new DirectDebitObstacle(DirectDebitObstacleKind::AlreadyCollected, $this->collectedRecord === null || $this->collectedRecord->isLegacyImport()
                ? sprintf('Für das Beitragsjahr %d wurde laut Sage-Übernahme bereits eingezogen.', $this->contributionYear)
                : sprintf(
                    'Für das Beitragsjahr %d wurde am %s bereits eine Lastschrift exportiert (fällig %s) – ein zweiter Export für dasselbe Jahr ist gesperrt.',
                    $this->contributionYear,
                    $this->collectedRecord->exportedAt->format('d.m.Y'),
                    $this->collectedRecord->collectionDate->format('d.m.Y'),
                ));
        }
        $remittance = trim($this->defaultRemittanceInformation);
        if ($remittance === '' || mb_strlen($remittance) > DirectDebitTransaction::MAX_REMITTANCE_LENGTH) {
            $obstacles[] = new DirectDebitObstacle(DirectDebitObstacleKind::InvalidRemittance, sprintf('Der Verwendungszweck muss zwischen 1 und %d Zeichen lang sein.', DirectDebitTransaction::MAX_REMITTANCE_LENGTH));
        }

        return $obstacles;
    }
}
