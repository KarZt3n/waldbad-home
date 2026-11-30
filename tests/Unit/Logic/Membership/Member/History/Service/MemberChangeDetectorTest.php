<?php

namespace App\Tests\Unit\Logic\Membership\Member\History\Service;

use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\History\Service\MemberChangeDetector;
use App\Logic\Membership\Member\Model\ContributionCharge;
use App\Logic\Membership\Member\Model\PayerType;
use App\Logic\Membership\Member\Model\Remark;
use App\Tests\Support\MemberFixture;
use PHPUnit\Framework\TestCase;

final class MemberChangeDetectorTest extends TestCase
{
    public function testReportsEveryChangedFieldWithOldAndNewValue(): void
    {
        $before = MemberFixture::member(city: 'Borkheide', email: null, emailConsent: false);
        $after = MemberFixture::member(city: 'Brück', email: 'max@example.test', emailConsent: true);

        self::assertEquals([
            new MemberFieldChange('city', 'Borkheide', 'Brück'),
            new MemberFieldChange('email', null, 'max@example.test'),
            new MemberFieldChange('emailConsent', 'false', 'true'),
        ], (new MemberChangeDetector())->detect($before, $after));
    }

    public function testFormatsEnumsDatesAndAmountsAsStoredValues(): void
    {
        $before = MemberFixture::member();
        $after = MemberFixture::member(payerType: PayerType::OtherMember, payerMemberId: 'payer-1')
            ->withContribution(null, 5000, 1500, 2026)
            ->withMandate(null, new \DateTimeImmutable('2026-03-01'), null);

        $changes = [];
        foreach ((new MemberChangeDetector())->detect($before, $after) as $change) {
            $changes[$change->field] = [$change->oldValue, $change->newValue];
        }

        self::assertSame(['self_payer', 'other_member'], $changes['payerType']);
        self::assertSame([null, 'payer-1'], $changes['payerMemberId']);
        self::assertSame(['sepa_direct_debit', 'not_specified'], $changes['paymentMethod']);
        self::assertSame(['3', null], $changes['nextBookingMonth']);
        self::assertSame([null, '5000'], $changes['contributionAmountCents']);
        self::assertSame([null, '2026'], $changes['contributionYear']);
        self::assertSame([null, '2026-03-01'], $changes['mandateValidFrom']);
        self::assertSame(['Bad-00001', null], $changes['mandateReference']);
    }

    public function testIgnoresRemarksAndVersion(): void
    {
        $remark = new Remark('remark-1', 'Karte ausgestellt.', 'Admin', new \DateTimeImmutable('2026-11-30 10:00'));

        self::assertSame([], (new MemberChangeDetector())->detect(
            MemberFixture::member(version: 3),
            MemberFixture::member(remarks: [$remark], version: 4),
        ));
    }

    public function testReportsAddedAndRemovedOneTimeCharges(): void
    {
        $kept = new ContributionCharge('charge-1', 'Beitrittsgebühr Einzelperson', 1000, new \DateTimeImmutable('2026-01-15'));
        $removed = new ContributionCharge('charge-2', 'Schlüsselpfand', 2500, new \DateTimeImmutable('2026-02-01'));
        $added = new ContributionCharge('charge-3', 'Beitrittsgebühr Familie', 2000, new \DateTimeImmutable('2026-11-30'));

        self::assertEquals([
            new MemberFieldChange('oneTimeCharges', 'Schlüsselpfand (25,00 €, 01.02.2026)', null),
            new MemberFieldChange('oneTimeCharges', null, 'Beitrittsgebühr Familie (20,00 €, 30.11.2026)'),
        ], (new MemberChangeDetector())->detect(
            MemberFixture::member(oneTimeCharges: [$kept, $removed]),
            MemberFixture::member(oneTimeCharges: [$kept, $added]),
        ));
    }
}
