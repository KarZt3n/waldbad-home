<?php

namespace App\Tests\Unit\Logic\Membership\DirectDebit\Service;

use App\Logic\Membership\ContributionRate\Manager\ContributionRateManagerInterface;
use App\Logic\Membership\ContributionRate\Model\ContributionCategory;
use App\Logic\Membership\ContributionRate\Model\ContributionRate;
use App\Logic\Membership\DirectDebit\Manager\DirectDebitCreditorManagerInterface;
use App\Logic\Membership\DirectDebit\Manager\DirectDebitRecordManagerInterface;
use App\Logic\Membership\DirectDebit\Model\DirectDebitRecord;
use App\Logic\Membership\DirectDebit\Model\SequenceType;
use App\Logic\Membership\DirectDebit\Model\DirectDebitCreditor;
use App\Logic\Membership\DirectDebit\Model\DirectDebitObstacle;
use App\Logic\Membership\DirectDebit\Model\DirectDebitObstacleKind;
use App\Logic\Membership\DirectDebit\Model\DirectDebitPosition;
use App\Logic\Membership\DirectDebit\Model\DirectDebitPositionKind;
use App\Logic\Membership\DirectDebit\Model\PayerDirectDebitDraft;
use App\Logic\Membership\DirectDebit\Service\PayerDirectDebitPlanner;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\ContributionCharge;
use App\Logic\Membership\Member\Model\FamilyRole;
use App\Logic\Membership\Member\Model\Member;
use App\Logic\Membership\Member\Model\MemberFunction;
use App\Logic\Membership\Member\Model\PayerType;
use App\Logic\Membership\Member\Model\PaymentDay;
use App\Logic\Membership\Member\Model\PaymentMethod;
use App\Logic\Membership\Member\Model\Salutation;
use App\Logic\Membership\PaymentInterval;
use PHPUnit\Framework\TestCase;

final class PayerDirectDebitPlannerTest extends TestCase
{
    private const string NOW = '2026-09-28 10:00:00';

    public function testCollectsPositionsOfPayerAndEveryoneThePayerPaysFor(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2020-03-01', charges: [
            new ContributionCharge('charge-new', 'Beitrittsgebühr Familie', 2000, new \DateTimeImmutable('2026-08-14')),
            new ContributionCharge('charge-old', 'Altgebühr', 500, new \DateTimeImmutable('2024-01-10')),
        ]);
        $child = $this->member('child', payerId: 'payer', category: ContributionCategory::FamilyChildPaying, amountCents: 3000, surchargeCents: null);
        $left = $this->member('left', payerId: 'payer', leftAt: '2026-06-30');
        $board = $this->member('board', payerId: 'payer', liable: false);

        $planner = $this->planner([$payer, $child, $left, $board]);
        $now = new \DateTimeImmutable(self::NOW);
        $positions = static fn (PayerDirectDebitDraft $draft): array => array_map(
            static fn (DirectDebitPosition $position): array => [$position->id, $position->label, $position->amountCents, $position->selectedByDefault],
            $draft->positions,
        );

        $draft = $planner->plan('child', $now);
        self::assertSame('payer', $draft->payer->id);
        self::assertSame(DirectDebitPositionKind::Contribution, $draft->kind);
        self::assertSame([], $draft->blockers);
        self::assertSame([], $draft->warnings);
        self::assertSame(
            [
                ['payer:contribution', 'Familie: Elternteil', 4000, true],
                ['child:contribution', 'Familie: Kind (zahlend)', 3000, true],
            ],
            $positions($draft),
        );
        self::assertSame('MANDAT-1 DE98ZZZ09999999999 Waldbad Borkheide e.V. Mitgliedsbeitrag', $draft->defaultRemittanceInformation);
        // Nächste Buchung 03/2027, Zahltag 01. — der 01.03.2027 ist ein Montag.
        self::assertSame('2027-03-01', $draft->defaultCollectionDate->format('Y-m-d'));

        $surcharge = $planner->plan('child', $now, DirectDebitPositionKind::WorkAssignmentSurcharge);
        self::assertSame([['payer:work_assignment_surcharge', 'Arbeitseinsatz-Pauschale', 1500, true]], $positions($surcharge));
        self::assertSame('MANDAT-1 DE98ZZZ09999999999 Waldbad Borkheide e.V. Arbeitseinsatz', $surcharge->defaultRemittanceInformation);

        // Noch nicht eingezogene Einmalgebühren sind alle vorausgewählt, unabhängig vom Jahr.
        $charges = $planner->plan('child', $now, DirectDebitPositionKind::OneTimeCharge);
        self::assertSame(
            [
                ['payer:charge:charge-new', 'Beitrittsgebühr Familie (berechnet am 14.08.2026)', 2000, true],
                ['payer:charge:charge-old', 'Altgebühr (berechnet am 10.01.2024)', 500, true],
            ],
            $positions($charges),
        );
        self::assertSame('charge-new', $charges->positions[0]->chargeId);
        self::assertSame('MANDAT-1 DE98ZZZ09999999999 Waldbad Borkheide e.V. Einmalgebühren', $charges->defaultRemittanceInformation);
    }

    public function testWorkAssignmentSurchargeIsCollectedOnceAYearInFullAtTheNextPaymentDay(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01', interval: PaymentInterval::Quarterly, nextBookingYear: 2028);
        $now = new \DateTimeImmutable(self::NOW);

        $draft = $this->planner([$payer], records: [$this->record(2026, SequenceType::Recurring, DirectDebitPositionKind::Contribution)])
            ->plan('payer', $now, DirectDebitPositionKind::WorkAssignmentSurcharge);

        // Voller Jahresbetrag trotz vierteljährlicher Zahlung; Jahr und Fälligkeit unabhängig von der „Nächsten Buchung“.
        self::assertSame(1500, $draft->defaultAmountCents());
        self::assertSame(2026, $draft->contributionYear);
        self::assertSame('2026-10-01', $draft->defaultCollectionDate->format('Y-m-d'));
        self::assertFalse($draft->alreadyCollected, 'Ein Beitragsexport zieht die Pauschale nicht mit ein.');
        self::assertSame(SequenceType::Recurring, $draft->defaultSequenceType);
    }

    public function testEarlierCombinedExportCountsForContributionAndSurchargeButNotForCharges(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01', nextBookingYear: 2026, charges: [
            new ContributionCharge('charge-1', 'Beitrittsgebühr', 2000, new \DateTimeImmutable('2026-08-14')),
        ]);
        $planner = $this->planner([$payer], records: [$this->record(2026, SequenceType::Recurring)]);
        $now = new \DateTimeImmutable(self::NOW);

        self::assertTrue($planner->plan('payer', $now)->alreadyCollected);
        self::assertTrue($planner->plan('payer', $now, DirectDebitPositionKind::WorkAssignmentSurcharge)->alreadyCollected);
        self::assertFalse($planner->plan('payer', $now, DirectDebitPositionKind::OneTimeCharge)->alreadyCollected);
    }

    public function testCollectedChargesAreNoLongerOffered(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01', charges: [
            new ContributionCharge('charge-1', 'Beitrittsgebühr', 2000, new \DateTimeImmutable('2026-08-14')),
            new ContributionCharge('charge-2', 'Schlüsselpfand', 1000, new \DateTimeImmutable('2026-09-01')),
        ]);

        $drafts = $this->planner([$payer], collectedChargeIds: ['charge-1'])->planAll(new \DateTimeImmutable(self::NOW), DirectDebitPositionKind::OneTimeCharge);

        self::assertCount(1, $drafts);
        self::assertSame(['charge-2'], array_map(static fn (DirectDebitPosition $position): ?string => $position->chargeId, $drafts[0]->positions));
        self::assertSame(1000, $drafts[0]->defaultAmountCents());
    }

    public function testPayerComesFirstFollowedByTheOthersFromOldestToYoungest(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2020-03-01', birthDate: '1990-01-01');
        $youngest = $this->member('youngest', payerId: 'payer', birthDate: '2015-06-01');
        $oldest = $this->member('oldest', payerId: 'payer', birthDate: '1960-02-02');
        $middle = $this->member('middle', payerId: 'payer', birthDate: '2008-03-03');

        $draft = $this->planner([$payer, $youngest, $oldest, $middle])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame(
            ['payer', 'oldest', 'middle', 'youngest'],
            array_values(array_unique(array_map(static fn (DirectDebitPosition $position): string => $position->memberId, $draft->positions))),
        );
    }

    public function testRecurringPositionsAreSplitByThePayersInterval(): void
    {
        $payer = $this->member('payer', interval: PaymentInterval::Quarterly, mandateValidFrom: '2020-03-01');

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame(1000, $draft->positions[0]->amountCents);
        self::assertSame(4000, $draft->positions[0]->annualAmountCents);
    }

    public function testBlocksPlaceholderIbanExpiredMandateAndIncompleteCreditor(): void
    {
        $payer = $this->member('payer', iban: 'DE36000000000000000000', mandateValidUntil: '2026-01-31');

        $draft = $this->planner([$payer], DirectDebitCreditor::empty())->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertCount(3, $draft->blockers);
        self::assertSame(
            [DirectDebitObstacleKind::IncompleteCreditor, DirectDebitObstacleKind::MissingBankAccount, DirectDebitObstacleKind::ExpiredMandate],
            array_map(static fn (DirectDebitObstacle $blocker): DirectDebitObstacleKind => $blocker->kind, $draft->blockers),
        );
        self::assertStringContainsString('abgelaufen', $draft->blockers[2]->message);
    }

    public function testMandateUnusedForThirtySixMonthsHasLapsed(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');
        $lastUse = new DirectDebitRecord('old', 'payer', 'MANDAT-1', 2023, SequenceType::Recurring, new \DateTimeImmutable('2023-03-01'), 4000, 'WB-1', new \DateTimeImmutable('2023-02-20 10:00:00'));

        $draft = $this->planner([$payer], records: [$lastUse])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame('2026-03-01', $draft->mandateLapsesOn?->format('Y-m-d'));
        self::assertSame([DirectDebitObstacleKind::ExpiredMandate], array_map(static fn (DirectDebitObstacle $blocker): DirectDebitObstacleKind => $blocker->kind, $draft->blockers));
        self::assertStringContainsString('verfallen', $draft->blockers[0]->message);
    }

    public function testMandateLapsingBeforeTheCollectionDateIsBlockedButOtherwiseNot(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');
        // Nächste Fälligkeit: 01.03.2027.
        $lapsesBefore = new DirectDebitRecord('r', 'payer', 'MANDAT-1', 2024, SequenceType::Recurring, new \DateTimeImmutable('2024-02-15'), 4000, 'WB-1', new \DateTimeImmutable('2024-02-01 10:00:00'));
        $lapsesAfter = new DirectDebitRecord('r', 'payer', 'MANDAT-1', 2024, SequenceType::Recurring, new \DateTimeImmutable('2024-03-15'), 4000, 'WB-1', new \DateTimeImmutable('2024-02-01 10:00:00'));
        $otherMandate = new DirectDebitRecord('r', 'payer', 'ALTES-MANDAT', 2020, SequenceType::Recurring, new \DateTimeImmutable('2020-03-01'), 4000, 'WB-1', new \DateTimeImmutable('2020-02-01 10:00:00'));

        self::assertCount(1, $this->planner([$payer], records: [$lapsesBefore])->plan('payer', new \DateTimeImmutable(self::NOW))->blockers);
        self::assertSame([], $this->planner([$payer], records: [$lapsesAfter])->plan('payer', new \DateTimeImmutable(self::NOW))->blockers);
        $unused = $this->planner([$payer], records: [$otherMandate])->plan('payer', new \DateTimeImmutable(self::NOW));
        self::assertSame([], $unused->blockers, 'Ein neues Mandat beginnt ohne Verfall.');
        self::assertNull($unused->mandateLapsesOn);
    }

    public function testFallsBackToJoinDateWhenMandateDateIsMissing(): void
    {
        $payer = $this->member('payer');

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame('2020-01-01', $draft->mandateSignedOn->format('Y-m-d'));
        self::assertStringContainsString('Eintrittsdatum 01.01.2020', $draft->warnings[0]);
    }

    /** Beitragsjahr 2027 (nächste Buchung 01/2027) wird im März 2027 am Zahltag eingezogen. */
    public function testCollectionDateIsMarchOfTheContributionYearOnThePaymentDay(): void
    {
        $payer = $this->member('payer', paymentDay: PaymentDay::Fifteenth, mandateValidFrom: '2020-03-01', nextBookingMonth: 1);

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame(2027, $draft->contributionYear);
        self::assertSame('2027-03-15', $draft->defaultCollectionDate->format('Y-m-d'));
    }

    /** Eine zurückliegende nächste Buchung (Sage-Übernahme) wird nicht nachgeholt: eingezogen wird das laufende Jahr. */
    public function testStaleNextBookingCollectsTheCurrentContributionYear(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01', nextBookingYear: 2015, contributionYear: 2026);

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame(2026, $draft->contributionYear);
        self::assertSame([], $draft->bulkExportObstacles());
        self::assertSame(4000, $draft->defaultAmountCents());
    }

    /**
     * Der Export für 2027 läuft noch 2026: Wer zum 31.12.2026 austritt, wird für 2027 nicht mehr
     * abgerechnet und blockiert den Zahler nicht mit seinem für 2026 berechneten Beitrag.
     */
    public function testMemberLeavingBeforeTheContributionYearIsNotCharged(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');
        $leaving = $this->member('leaving', payerId: 'payer', leftAt: '2026-12-31', contributionYear: 2026);

        $draft = $this->planner([$payer, $leaving])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame(2027, $draft->contributionYear);
        self::assertSame([], $draft->bulkExportObstacles());
        self::assertSame(['Payer Muster'], array_values(array_unique(array_map(static fn (DirectDebitPosition $position): string => $position->memberName, $draft->positions))));
    }

    /** Ist das laufende Jahr bei veralteter Buchung schon eingezogen (Sage), folgt das nächste Jahr. */
    public function testStaleNextBookingSkipsAlreadyCollectedYears(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01', nextBookingYear: 2016, contributionYear: 2027);

        $draft = $this->planner([$payer], records: [$this->record(2026, SequenceType::Recurring)])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame(2027, $draft->contributionYear);
        self::assertFalse($draft->alreadyCollected);
        self::assertSame([], $draft->bulkExportObstacles());
        self::assertSame('2027-03-01', $draft->defaultCollectionDate->format('Y-m-d'));
    }

    /** Ist der März des Beitragsjahres schon vorbei (verspäteter Export), gilt der nächste Zahltag. */
    public function testLateExportFallsBackToTheNextPaymentDay(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $overdue = $this->member('overdue', mandateValidFrom: '2020-03-01', nextBookingYear: 2026);
        $without = $this->member('without', mandateValidFrom: '2020-03-01', nextBookingYear: null);
        $planner = $this->planner([$overdue, $without]);

        self::assertSame('2026-10-01', $planner->plan('overdue', $now)->defaultCollectionDate->format('Y-m-d'));
        self::assertSame('2026-10-01', $planner->plan('without', $now)->defaultCollectionDate->format('Y-m-d'));
    }

    public function testCollectionDateOnAWeekendMovesToMonday(): void
    {
        // Der 01.03.2031 ist ein Samstag.
        $payer = $this->member('payer', mandateValidFrom: '2020-03-01', nextBookingYear: 2031);

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable('2030-11-13 09:00:00'));

        self::assertSame('2031-03-03', $draft->defaultCollectionDate->format('Y-m-d'));
    }

    public function testMemberWhoJoinedThisYearGetsAFirstDebitForTheJoiningYearRightAway(): void
    {
        // Antrag angenommen im Sept. 2026: nächste Buchung steht auf 03/2027, der Beitrag 2026 fehlt noch.
        // Bei der Aufnahme wird der Beitrag für das laufende Jahr berechnet.
        $payer = $this->member('payer', paymentDay: PaymentDay::Fifteenth, joinedAt: '2026-09-01', contributionYear: 2026);

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertTrue($draft->joiningYearDebit);
        self::assertSame([], $draft->bulkExportObstacles());
        self::assertSame(2026, $draft->contributionYear);
        self::assertSame(SequenceType::First, $draft->defaultSequenceType);
        self::assertSame('2026-10-15', $draft->defaultCollectionDate->format('Y-m-d'));
        self::assertNull($draft->lastRecord);
    }

    public function testAfterTheJoiningYearDebitTheNextBookingFollowsAsRecurringDebit(): void
    {
        $payer = $this->member('payer', paymentDay: PaymentDay::Fifteenth, joinedAt: '2026-09-01');
        $joiningDebit = $this->record(2026, SequenceType::First);

        $draft = $this->planner([$payer], records: [$joiningDebit])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertFalse($draft->joiningYearDebit);
        self::assertSame(2027, $draft->contributionYear);
        self::assertSame(SequenceType::Recurring, $draft->defaultSequenceType);
        self::assertSame('2027-03-15', $draft->defaultCollectionDate->format('Y-m-d'));
        self::assertSame($joiningDebit, $draft->lastRecord);
    }

    public function testImportedMemberWithoutHistoryGetsARecurringDebit(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertFalse($draft->joiningYearDebit);
        self::assertSame(SequenceType::Recurring, $draft->defaultSequenceType);
    }

    public function testWarnsWhenTheContributionYearWasAlreadyDebited(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');

        $draft = $this->planner([$payer], records: [$this->record(2027, SequenceType::Recurring)])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertStringContainsString('Für 2027 wurde bereits', $draft->warnings[0]);
    }

    public function testSageMarkedMandateOfAMemberJoinedThisYearGetsNoSecondJoiningYearDebit(): void
    {
        // In Sage 2026 eingetreten, Mandat 2026 unterschrieben und dort bereits eingezogen.
        $payer = $this->member('payer', mandateValidFrom: '2026-02-01', joinedAt: '2026-02-01');
        $sage = new DirectDebitRecord('sage', 'payer', 'MANDAT-1', 2026, SequenceType::Recurring, new \DateTimeImmutable('2026-09-28'), 0, DirectDebitRecord::LEGACY_IMPORT_MESSAGE_ID, new \DateTimeImmutable('2026-09-28 12:00:00'));

        $draft = $this->planner([$payer], records: [$sage])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertFalse($draft->joiningYearDebit);
        self::assertSame(2027, $draft->contributionYear);
        self::assertSame(SequenceType::Recurring, $draft->defaultSequenceType);
        self::assertTrue($draft->lastRecord?->isLegacyImport());
    }

    public function testAlreadyCollectedContributionYearIsAnObstacleForTheBulkExport(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');

        $draft = $this->planner([$payer], records: [$this->record(2027, SequenceType::Recurring)])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertTrue($draft->alreadyCollected);
        self::assertEquals([new DirectDebitObstacle(DirectDebitObstacleKind::AlreadyCollected, 'Für das Beitragsjahr 2027 wurde am 20.09.2026 bereits eine Lastschrift exportiert (fällig 15.10.2026) – ein zweiter Export für dasselbe Jahr ist gesperrt.')], $draft->bulkExportObstacles());
        self::assertSame(4000, $draft->defaultAmountCents());
    }

    /**
     * Nach dem Export für 2026 steht die nächste Buchung auf 2027 — abgebucht wird erst, wenn der
     * Beitrag aller abgerechneten Mitglieder für 2027 berechnet ist. Arbeitseinsatz und Einmalgebühren
     * hängen nicht am Beitragsjahr.
     */
    public function testContributionNotCalculatedForTheContributionYearIsABlocker(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2015-03-01');
        $child = $this->member('child', payerId: 'payer', contributionYear: 2026);
        $now = new \DateTimeImmutable(self::NOW);
        $planner = $this->planner([$payer, $child]);

        $draft = $planner->plan('payer', $now);

        self::assertSame(2027, $draft->contributionYear);
        self::assertEquals([new DirectDebitObstacle(
            DirectDebitObstacleKind::ContributionNotCalculated,
            'Der Beitrag für 2027 ist noch nicht berechnet (Child Muster: für 2026). Zuerst unter Mitglieder „Beiträge neu berechnen“ für 2027 ausführen.',
        )], $draft->bulkExportObstacles());
        self::assertSame([], $planner->plan('payer', $now, DirectDebitPositionKind::WorkAssignmentSurcharge)->blockers);
        self::assertSame([], $planner->plan('payer', $now, DirectDebitPositionKind::OneTimeCharge)->blockers);
    }

    /**
     * `planAll()` plant jeden Zahler genau einmal — dieselben Positionen wie `plan()` —, Mitglieder
     * mit Zahler nur über diesen. Ein Mitglied ohne existierenden Zahler wird als eigener, blockierter
     * Zahler geführt, statt stillschweigend nie eingezogen zu werden.
     */
    public function testPlanAllPlansEveryPayerOnceAndBlocksMembersWithoutAnExistingPayer(): void
    {
        $payer = $this->member('payer', mandateValidFrom: '2020-03-01');
        $child = $this->member('child', payerId: 'payer', category: ContributionCategory::FamilyChildPaying, amountCents: 3000, surchargeCents: null);
        $orphan = $this->member('orphan', payerId: 'deleted-payer', surchargeCents: null);
        $now = new \DateTimeImmutable(self::NOW);
        $planner = $this->planner([$payer, $child, $orphan]);

        $drafts = $planner->planAll($now);

        self::assertSame(['payer', 'orphan'], array_map(static fn (PayerDirectDebitDraft $draft): string => $draft->payer->id, $drafts));
        self::assertEquals($planner->plan('child', $now)->positions, $drafts[0]->positions);
        self::assertSame([], $drafts[0]->blockers);
        self::assertSame(4000, $drafts[1]->defaultAmountCents());
        self::assertSame([DirectDebitObstacleKind::MissingPayer, DirectDebitObstacleKind::MissingBankAccount, DirectDebitObstacleKind::MissingMandate], array_map(static fn (DirectDebitObstacle $blocker): DirectDebitObstacleKind => $blocker->kind, $drafts[1]->blockers));
    }

    public function testOtherPaymentMethodIsTheOnlyPayerObstacleEvenWithoutBankAccountAndMandate(): void
    {
        $payer = $this->member('payer', iban: 'DE36000000000000000000', mandateValidFrom: '2020-03-01', paymentMethod: PaymentMethod::BankTransfer);

        $draft = $this->planner([$payer])->plan('payer', new \DateTimeImmutable(self::NOW));

        self::assertSame([DirectDebitObstacleKind::OtherPaymentMethod], array_map(static fn (DirectDebitObstacle $blocker): DirectDebitObstacleKind => $blocker->kind, $draft->blockers));
    }

    /**
     * Ein ausgetretener Zahler, der noch für aktive Mitglieder zahlt, wird für diese weiter
     * eingezogen (mit Hinweis), sein eigener Beitrag entfällt; ohne aktive Mitglieder taucht er in
     * `planAll()` gar nicht mehr auf.
     */
    public function testLeftPayerIsStillCollectedForActiveMembersAndSkippedWithoutThem(): void
    {
        $leftPayer = $this->member('payer', leftAt: '2026-06-30', mandateValidFrom: '2020-03-01');
        $child = $this->member('child', payerId: 'payer', category: ContributionCategory::FamilyChildPaying, amountCents: 3000, surchargeCents: null);
        $leftAlone = $this->member('alone', leftAt: '2025-12-31', mandateValidFrom: '2020-03-01');
        $now = new \DateTimeImmutable(self::NOW);
        $planner = $this->planner([$leftPayer, $child, $leftAlone]);

        $draft = $planner->plan('child', $now);
        self::assertSame([], $draft->blockers);
        self::assertSame(['child'], array_values(array_unique(array_map(static fn (DirectDebitPosition $position): string => $position->memberId, $draft->positions))));
        self::assertSame(3000, $draft->defaultAmountCents());
        self::assertNotEmpty(array_filter($draft->warnings, static fn (string $warning): bool => str_contains($warning, 'zum 30.06.2026 ausgetreten')));
        self::assertSame(['payer'], array_map(static fn (PayerDirectDebitDraft $each): string => $each->payer->id, $planner->planAll($now)));
    }

    private function record(int $contributionYear, SequenceType $sequenceType, ?DirectDebitPositionKind $kind = null): DirectDebitRecord
    {
        return new DirectDebitRecord('record', 'payer', 'MANDAT-1', $contributionYear, $sequenceType, new \DateTimeImmutable('2026-10-15'), 7500, 'WB-1', new \DateTimeImmutable('2026-09-20 10:00:00'), $kind);
    }

    /**
     * @param list<Member>            $members
     * @param list<DirectDebitRecord> $records
     * @param list<string>            $collectedChargeIds
     */
    private function planner(array $members, ?DirectDebitCreditor $creditor = null, array $records = [], array $collectedChargeIds = []): PayerDirectDebitPlanner
    {
        $byId = [];
        foreach ($members as $member) {
            $byId[$member->id] = $member;
        }
        $memberManager = $this->createStub(MemberManagerInterface::class);
        $memberManager->method('get')->willReturnCallback(static fn (string $id): Member => $byId[$id]);
        $memberManager->method('findByPayerMemberId')->willReturnCallback(
            static fn (string $payerId): array => array_values(array_filter($members, static fn (Member $member): bool => $member->payerMemberId === $payerId)),
        );
        $memberManager->method('search')->willReturn($members);

        $labels = [
            ContributionCategory::FamilyAdult->value => 'Familie: Elternteil',
            ContributionCategory::FamilyChildPaying->value => 'Familie: Kind (zahlend)',
        ];
        $rates = $this->createStub(ContributionRateManagerInterface::class);
        $rates->method('findByCategory')->willReturnCallback(
            static fn (ContributionCategory $category): ?ContributionRate => isset($labels[$category->value])
                ? new ContributionRate($category->value, $category, $labels[$category->value], 0, PaymentInterval::Yearly)
                : null,
        );
        $rates->method('list')->willReturn(array_map(
            static fn (string $category, string $label): ContributionRate => new ContributionRate($category, ContributionCategory::from($category), $label, 0, PaymentInterval::Yearly),
            array_keys($labels),
            array_values($labels),
        ));

        $creditors = $this->createStub(DirectDebitCreditorManagerInterface::class);
        $creditors->method('get')->willReturn($creditor ?? new DirectDebitCreditor('Waldbad Borkheide e.V.', 'DE98ZZZ09999999999', 'DE02120300000000202051', null));

        $recordManager = $this->createStub(DirectDebitRecordManagerInterface::class);
        $recordManager->method('findByPayerMemberId')->willReturn($records);
        $recordManager->method('findAll')->willReturn($records);
        $recordManager->method('findCollectedChargeIds')->willReturn($collectedChargeIds);

        return new PayerDirectDebitPlanner($memberManager, $rates, $creditors, $recordManager);
    }

    /**
     * @param list<ContributionCharge> $charges
     */
    private function member(
        string $id,
        ?string $payerId = null,
        ContributionCategory $category = ContributionCategory::FamilyAdult,
        int $amountCents = 4000,
        ?int $surchargeCents = 1500,
        ?string $leftAt = null,
        bool $liable = true,
        string $iban = 'DE89370400440532013000',
        PaymentInterval $interval = PaymentInterval::Yearly,
        PaymentDay $paymentDay = PaymentDay::First,
        ?string $mandateValidFrom = null,
        ?string $mandateValidUntil = null,
        array $charges = [],
        string $birthDate = '1985-05-05',
        ?int $nextBookingYear = 2027,
        int $nextBookingMonth = 3,
        ?int $contributionYear = null,
        string $joinedAt = '2020-01-01',
        PaymentMethod $paymentMethod = PaymentMethod::SepaDirectDebit,
    ): Member {
        $isPayer = $payerId === null;

        return new Member(
            id: $id,
            memberNumber: 'Bad-'.$id,
            primaryMemberNumber: 'Bad-payer',
            salutation: Salutation::Diverse,
            lastName: 'Muster',
            firstName: ucfirst($id),
            birthDate: new \DateTimeImmutable($birthDate),
            street: 'Kirchanger 14',
            postalCode: '14822',
            city: 'Borkheide',
            email: null,
            phone: null,
            familyRole: $isPayer ? FamilyRole::Head : FamilyRole::Child,
            joinedAt: new \DateTimeImmutable($joinedAt),
            leftAt: $leftAt === null ? null : new \DateTimeImmutable($leftAt),
            function: $liable ? MemberFunction::Member : MemberFunction::Board,
            accountHolder: $isPayer ? 'Payer Muster' : null,
            iban: $isPayer ? $iban : null,
            bankName: null,
            mandateReference: $isPayer ? 'MANDAT-1' : null,
            paymentMethod: $paymentMethod,
            paymentInterval: $interval,
            paymentDay: $paymentDay,
            payerType: $isPayer ? PayerType::SelfPayer : PayerType::OtherMember,
            payerMemberId: $payerId,
            nextBookingMonth: $nextBookingYear === null ? null : $nextBookingMonth,
            nextBookingYear: $nextBookingYear,
            contributionCategory: $category,
            contributionAmountCents: $amountCents,
            workAssignmentSurchargeCents: $surchargeCents,
            remarks: [],
            oneTimeCharges: $charges,
            version: 0,
            contributionLiable: $liable,
            mandateValidFrom: $mandateValidFrom === null ? null : new \DateTimeImmutable($mandateValidFrom),
            mandateValidUntil: $mandateValidUntil === null ? null : new \DateTimeImmutable($mandateValidUntil),
            contributionYear: $contributionYear ?? $nextBookingYear ?? 2026,
        );
    }
}
