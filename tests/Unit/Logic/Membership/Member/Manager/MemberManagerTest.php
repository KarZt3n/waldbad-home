<?php

namespace App\Tests\Unit\Logic\Membership\Member\Manager;

use App\Logic\Common\ClockInterface;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\Membership\Member\History\Mapping\MemberChangeFactory;
use App\Logic\Membership\Member\History\MemberChangeOriginResolverInterface;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\History\Model\MemberChangeAction;
use App\Logic\Membership\Member\History\Model\MemberChangeActor;
use App\Logic\Membership\Member\History\Model\MemberChangeActorType;
use App\Logic\Membership\Member\History\Model\MemberChangeKind;
use App\Logic\Membership\Member\History\Model\MemberChangeOrigin;
use App\Logic\Membership\Member\History\Model\MemberFieldChange;
use App\Logic\Membership\Member\History\Service\MemberChangeDetector;
use App\Logic\Membership\Member\Manager\MemberManager;
use App\Logic\Membership\Member\MemberProcessorInterface;
use App\Logic\Membership\Member\MemberProviderInterface;
use App\Logic\Membership\Member\Model\Member;
use App\Logic\Membership\Member\Model\MemberSnapshot;
use App\Tests\Support\MemberFixture;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class MemberManagerTest extends TestCase
{
    private MemberProviderInterface&Stub $provider;
    private MemberProcessorInterface&MockObject $processor;
    private MemberManager $manager;

    protected function setUp(): void
    {
        $this->provider = $this->createStub(MemberProviderInterface::class);
        $this->processor = $this->createMock(MemberProcessorInterface::class);
        $originResolver = $this->createStub(MemberChangeOriginResolverInterface::class);
        $originResolver->method('current')->willReturn(new MemberChangeOrigin(new MemberChangeActor(MemberChangeActorType::User, 'Kassenwart'), MemberChangeAction::TransferPayer));
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-11-30 12:00:00'));
        $identifiers = $this->createStub(IdentifierGeneratorInterface::class);
        $identifiers->method('generate')->willReturn('change-1');
        $this->manager = new MemberManager(
            $this->provider,
            $this->processor,
            new MemberChangeFactory(new MemberChangeDetector(), $originResolver, $clock, $identifiers),
        );
    }

    public function testSavingAChangedMemberRecordsWhoChangedWhichFieldWhenThroughWhichFunction(): void
    {
        $this->provider->method('find')->willReturn(MemberFixture::member(city: 'Borkheide'));
        $changed = MemberFixture::member(city: 'Brück');
        $this->processor->expects(self::once())->method('save')
            ->with($changed, new MemberChange(
                id: 'change-1',
                memberId: 'member-1',
                kind: MemberChangeKind::Updated,
                actor: new MemberChangeActor(MemberChangeActorType::User, 'Kassenwart'),
                action: MemberChangeAction::TransferPayer,
                occurredAt: new \DateTimeImmutable('2026-11-30 12:00:00'),
                fieldChanges: [new MemberFieldChange('city', 'Borkheide', 'Brück')],
            ))
            ->willReturn($changed);

        $this->manager->save($changed);
    }

    public function testSavingWithoutFieldChangesRecordsNothing(): void
    {
        $member = MemberFixture::member();
        $this->provider->method('find')->willReturn($member);
        $this->processor->expects(self::once())->method('save')->with($member, null)->willReturn($member);

        $this->manager->save($member);
    }

    public function testCreatingAMemberRecordsTheCreation(): void
    {
        $new = MemberFixture::member(version: 0);
        $this->processor->expects(self::once())->method('save')
            ->with($new, self::callback(static fn (?MemberChange $change): bool => $change?->kind === MemberChangeKind::Created && $change->fieldChanges === []))
            ->willReturn($new);

        $this->manager->save($new);
    }

    public function testSaveAllOnlyRecordsMembersThatActuallyChanged(): void
    {
        $unchanged = MemberFixture::member(id: 'member-1', memberNumber: 'Bad-00001');
        $before = MemberFixture::member(id: 'member-2', memberNumber: 'Bad-00002');
        $changed = $before->withContribution(null, 5000, null, 2026);
        $this->provider->method('find')->willReturnCallback(static fn (string $id): Member => $id === 'member-1' ? $unchanged : $before);
        $this->processor->expects(self::once())->method('saveAll')
            ->with([$unchanged, $changed], self::callback(static fn (array $changes): bool => count($changes) === 1
                && $changes[0] instanceof MemberChange
                && $changes[0]->memberId === 'member-2'));

        $this->manager->saveAll([$unchanged, $changed]);
    }

    public function testDeletingRecordsTheDeletion(): void
    {
        $this->processor->expects(self::once())->method('delete')
            ->with('member-1', self::callback(static fn (?MemberChange $change): bool => $change?->kind === MemberChangeKind::Deleted && $change->memberId === 'member-1'));

        $this->manager->delete('member-1');
    }

    public function testRestoringRecordsOverwrittenFields(): void
    {
        $this->provider->method('find')->willReturn(MemberFixture::member(city: 'Brück'));
        $snapshot = new MemberSnapshot(MemberFixture::member(city: 'Borkheide'), new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-01-01'), null);
        $this->processor->expects(self::once())->method('restoreAll')
            ->with([$snapshot], self::callback(static fn (array $changes): bool => $changes[0] instanceof MemberChange
                && $changes[0]->kind === MemberChangeKind::Restored
                && $changes[0]->fieldChanges == [new MemberFieldChange('city', 'Brück', 'Borkheide')]));

        $this->manager->restoreAll([$snapshot]);
    }
}
