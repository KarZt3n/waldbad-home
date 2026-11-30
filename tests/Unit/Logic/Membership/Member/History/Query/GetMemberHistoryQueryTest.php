<?php

namespace App\Tests\Unit\Logic\Membership\Member\History\Query;

use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\History\Manager\MemberChangeManagerInterface;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\History\Model\MemberChangeActor;
use App\Logic\Membership\Member\History\Model\MemberChangeActorType;
use App\Logic\Membership\Member\History\Model\MemberChangeKind;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\History\Query\GetMemberHistoryQuery;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\Member;
use App\Tests\Support\MemberFixture;
use PHPUnit\Framework\TestCase;

final class GetMemberHistoryQueryTest extends TestCase
{
    public function testShowsPayersByNameAndNumberAndKeepsTheIdOfDeletedPayers(): void
    {
        $members = $this->createStub(MemberManagerInterface::class);
        $members->method('get')->willReturnCallback(static fn (string $id): Member => match ($id) {
            'member-1' => MemberFixture::member(),
            'payer-1' => MemberFixture::member(id: 'payer-1', memberNumber: 'Bad-00042'),
            default => throw new MemberNotFoundException($id),
        });
        $changes = $this->createStub(MemberChangeManagerInterface::class);
        $changes->method('findByMemberId')->willReturn([new MemberChange(
            id: 'change-1',
            memberId: 'member-1',
            kind: MemberChangeKind::Updated,
            actor: new MemberChangeActor(MemberChangeActorType::User, 'Kassenwart'),
            action: null,
            occurredAt: new \DateTimeImmutable('2026-11-30 12:00:00'),
            fieldChanges: [
                new MemberFieldChange('payerMemberId', 'deleted-payer', 'payer-1'),
                new MemberFieldChange('city', 'Borkheide', 'Brück'),
            ],
        )]);

        $entries = (new GetMemberHistoryQuery($members, $changes))->execute('member-1')->entries;

        self::assertCount(1, $entries);
        self::assertSame('Kassenwart', $entries[0]->actorDisplayName);
        self::assertEquals([
            new MemberFieldChange('payerMemberId', 'deleted-payer', 'Max Muster (Bad-00042)'),
            new MemberFieldChange('city', 'Borkheide', 'Brück'),
        ], $entries[0]->fieldChanges);
    }

    public function testFailsForAnUnknownMember(): void
    {
        $members = $this->createStub(MemberManagerInterface::class);
        $members->method('get')->willThrowException(new MemberNotFoundException('missing'));

        $this->expectException(MemberNotFoundException::class);
        (new GetMemberHistoryQuery($members, $this->createStub(MemberChangeManagerInterface::class)))->execute('missing');
    }
}
