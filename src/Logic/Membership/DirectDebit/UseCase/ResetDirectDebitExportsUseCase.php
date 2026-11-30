<?php

namespace App\Logic\Membership\DirectDebit\UseCase;

use App\Logic\Membership\DirectDebit\DirectDebitBookingTransactionInterface;
use App\Logic\Membership\DirectDebit\Dto\ResetDirectDebitExportsResponse;
use App\Logic\Membership\DirectDebit\Manager\DirectDebitRecordManagerInterface;
use App\Logic\Membership\DirectDebit\Model\DirectDebitPositionKind;
use App\Logic\Membership\DirectDebit\Model\DirectDebitRecord;
use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\Member;

/**
 * Setzt einen Zahler oder alle auf „noch kein Export gezogen“ zurück — zum wiederholten Testen der
 * Exporte auf dem Entwicklungssystem (die UI bietet es nur dort an): Lastschrift-Historie aller Arten
 * und die dabei als eingezogen vermerkten Einmalgebühren entfallen, und die „Nächste Buchung“ steht
 * wieder auf dem ältesten exportierten Beitragsjahr. Ausnahme ist eine Eintrittsjahr-Lastschrift:
 * Sie hat die nächste Buchung nicht vorgerückt (siehe `PayerDirectDebitPlanner`), dort bleibt das
 * Folgejahr. Aus Sage übernommene Einträge und Gebühren sind echte frühere Einzüge und bleiben.
 */
readonly class ResetDirectDebitExportsUseCase
{
    public function __construct(
        private DirectDebitRecordManagerInterface $records,
        private MemberManagerInterface $members,
        private DirectDebitBookingTransactionInterface $transaction,
    ) {
    }

    public function execute(?string $payerMemberId): ResetDirectDebitExportsResponse
    {
        $records = array_values(array_filter(
            $payerMemberId === null ? $this->records->findAll() : $this->records->findByPayerMemberId($payerMemberId),
            static fn (DirectDebitRecord $record): bool => !$record->isLegacyImport(),
        ));

        $resetPayers = [];
        foreach ($this->firstContributionYearByPayer($records) as $payerId => $year) {
            $payer = $this->findMember($payerId);
            if ($payer === null || $payer->nextBookingYear === null) {
                continue;
            }
            $nextBookingYear = (int) $payer->joinedAt->format('Y') === $year ? $year + 1 : $year;
            if ($payer->nextBookingYear !== $nextBookingYear) {
                $resetPayers[] = $payer->withNextBooking($payer->nextBookingMonth ?? 3, $nextBookingYear);
            }
        }

        $this->transaction->execute(function () use ($records, $resetPayers): void {
            $this->records->deleteAll(array_map(static fn (DirectDebitRecord $record): string => $record->id, $records));
            $this->members->saveAll($resetPayers);
        });

        return new ResetDirectDebitExportsResponse(count($records), count($resetPayers));
    }

    /**
     * Nur Beitragsexporte rücken die nächste Buchung vor — dazu zählen auch die alten, kombinierten
     * Exporte ohne Art.
     *
     * @param list<DirectDebitRecord> $records
     *
     * @return array<string, int>
     */
    private function firstContributionYearByPayer(array $records): array
    {
        $years = [];
        foreach ($records as $record) {
            if ($record->covers(DirectDebitPositionKind::Contribution)) {
                $years[$record->payerMemberId] = min($years[$record->payerMemberId] ?? $record->contributionYear, $record->contributionYear);
            }
        }

        return $years;
    }

    private function findMember(string $id): ?Member
    {
        try {
            return $this->members->get($id);
        } catch (MemberNotFoundException) {
            return null;
        }
    }
}
