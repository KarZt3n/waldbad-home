<?php

namespace App\Tests\Unit\Logic\Membership\DirectDebit\UseCase;

use App\Logic\Membership\DirectDebit\DirectDebitBookingTransactionInterface;
use App\Logic\Membership\DirectDebit\Manager\DirectDebitRecordManagerInterface;
use App\Logic\Membership\DirectDebit\Model\DirectDebitPositionKind;
use App\Logic\Membership\DirectDebit\Model\DirectDebitRecord;
use App\Logic\Membership\DirectDebit\Model\SequenceType;
use App\Logic\Membership\DirectDebit\UseCase\ResetDirectDebitExportsUseCase;
use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\Member;
use App\Tests\Support\MemberFixture;
use PHPUnit\Framework\TestCase;

final class ResetDirectDebitExportsUseCaseTest extends TestCase
{
    public function testRemovesExportsAndMovesTheNextBookingBackToTheFirstExportedYear(): void
    {
        // Bestandsmitglied: Beiträge 2026 und 2027 exportiert → nächste Buchung 2028.
        $payer = MemberFixture::member(id: 'payer-1')->withNextBooking(3, 2028);
        $records = $this->createMock(DirectDebitRecordManagerInterface::class);
        $records->expects(self::once())->method('findByPayerMemberId')->with('payer-1')->willReturn([
            $this->record('r-2027', 'payer-1', 2027, DirectDebitPositionKind::Contribution),
            $this->record('r-surcharge', 'payer-1', 2027, DirectDebitPositionKind::WorkAssignmentSurcharge),
            $this->record('r-2026', 'payer-1', 2026, DirectDebitPositionKind::Contribution),
            $this->record('r-sage', 'payer-1', 2025, DirectDebitPositionKind::Contribution, DirectDebitRecord::LEGACY_IMPORT_MESSAGE_ID),
        ]);
        $records->expects(self::once())->method('deleteAll')->with(['r-2027', 'r-surcharge', 'r-2026']);
        $members = $this->createMock(MemberManagerInterface::class);
        $members->method('get')->willReturn($payer);
        $members->expects(self::once())->method('saveAll')->with(self::callback(
            static fn (array $saved): bool => count($saved) === 1 && $saved[0] instanceof Member && $saved[0]->nextBookingYear === 2026 && $saved[0]->nextBookingMonth === 3,
        ));

        $result = $this->useCase($records, $members)->execute('payer-1');

        self::assertSame(3, $result->removedExports);
        self::assertSame(1, $result->resetPayers);
    }

    public function testAfterAnEntryYearDebitTheNextBookingStaysOnTheFollowingYear(): void
    {
        // Eingetreten 2026, Eintrittsjahr-Lastschrift 2026: Die nächste Buchung stand schon vorher auf 2027.
        $joined2026 = MemberFixture::member(id: 'payer-1', joinedAt: '2026-08-01')->withNextBooking(3, 2027);
        $records = $this->createStub(DirectDebitRecordManagerInterface::class);
        $records->method('findAll')->willReturn([$this->record('r-2026', 'payer-1', 2026, DirectDebitPositionKind::Contribution)]);
        $members = $this->createMock(MemberManagerInterface::class);
        $members->method('get')->willReturn($joined2026);
        $members->expects(self::once())->method('saveAll')->with([]);

        self::assertSame(0, $this->useCase($records, $members)->execute(null)->resetPayers);
    }

    public function testSkipsDeletedPayers(): void
    {
        $records = $this->createStub(DirectDebitRecordManagerInterface::class);
        $records->method('findAll')->willReturn([$this->record('r-1', 'gone', 2026, DirectDebitPositionKind::Contribution)]);
        $members = $this->createMock(MemberManagerInterface::class);
        $members->method('get')->willThrowException(new MemberNotFoundException('gone'));
        $members->expects(self::once())->method('saveAll')->with([]);

        self::assertSame(1, $this->useCase($records, $members)->execute(null)->removedExports);
    }

    private function useCase(DirectDebitRecordManagerInterface $records, MemberManagerInterface $members): ResetDirectDebitExportsUseCase
    {
        $transaction = $this->createStub(DirectDebitBookingTransactionInterface::class);
        $transaction->method('execute')->willReturnCallback(static function (callable $work): void { $work(); });

        return new ResetDirectDebitExportsUseCase($records, $members, $transaction);
    }

    private function record(string $id, string $payerId, int $year, DirectDebitPositionKind $kind, string $messageId = 'MSG-1'): DirectDebitRecord
    {
        $at = new \DateTimeImmutable('2026-03-01');

        return new DirectDebitRecord($id, $payerId, 'WV-1', $year, SequenceType::Recurring, $at, 5000, $messageId, $at, $kind);
    }
}
