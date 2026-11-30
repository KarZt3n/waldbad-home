<?php

namespace App\Tests\Unit\Logic\Membership\Member\Orchestrator;

use App\Logic\Common\ClockInterface;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\Membership\Member\Dto\ContributionOutcome;
use App\Logic\Membership\Member\Dto\CreateMemberRequest;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Mapping\MemberModelFactory;
use App\Logic\Membership\Member\MemberNumberGeneratorInterface;
use App\Logic\Membership\Member\Model\{FamilyRole, Member, MemberFunction, PayerType, PaymentDay, PaymentMethod, Salutation};
use App\Logic\Membership\Member\Orchestrator\MemberOnboardingOrchestrator;
use App\Logic\Membership\Member\Service\MemberContributionCalculator;
use App\Logic\Membership\Member\Service\MemberOneTimeChargeResolver;
use App\Logic\Membership\PaymentInterval;
use PHPUnit\Framework\TestCase;

final class MemberOnboardingOrchestratorTest extends TestCase
{
    public function testNewSepaSelfPayerGetsTheFirstMandateDatedOnJoining(): void
    {
        $saved = $this->onboard($this->request(PaymentMethod::SepaDirectDebit, mandateReference: null), newMembership: true);

        self::assertSame('WV-Bad-00007-00001', $saved->mandateReference);
        self::assertSame('2026-11-30', $saved->mandateValidFrom?->format('Y-m-d'));
    }

    public function testAGivenMandateIsKept(): void
    {
        $saved = $this->onboard($this->request(PaymentMethod::SepaDirectDebit, mandateReference: 'ALT-1'), newMembership: true);

        self::assertSame('ALT-1', $saved->mandateReference);
    }

    public function testNoMandateWithoutSepaOrForImportedMembers(): void
    {
        self::assertNull($this->onboard($this->request(PaymentMethod::BankTransfer, mandateReference: null), newMembership: true)->mandateReference);
        self::assertNull($this->onboard($this->request(PaymentMethod::SepaDirectDebit, mandateReference: null), newMembership: false)->mandateReference);
    }

    private function onboard(CreateMemberRequest $request, bool $newMembership): Member
    {
        $members = $this->createStub(MemberManagerInterface::class);
        $members->method('findByPrimaryMemberNumber')->willReturn([]);
        $members->method('save')->willReturnArgument(0);
        $numbers = $this->createStub(MemberNumberGeneratorInterface::class);
        $numbers->method('next')->willReturn('Bad-00007');
        $identifiers = $this->createStub(IdentifierGeneratorInterface::class);
        $identifiers->method('generate')->willReturn('member-7');
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2026-11-30 12:00'));
        $calculator = $this->createStub(MemberContributionCalculator::class);
        $calculator->method('calculate')->willReturn(new ContributionOutcome(null, 5000, null));
        $charges = $this->createStub(MemberOneTimeChargeResolver::class);
        $charges->method('resolveForNewMember')->willReturn([]);

        return (new MemberOnboardingOrchestrator($members, $numbers, $identifiers, $clock, new MemberModelFactory(), $calculator, $charges))
            ->createFromRequest($request, newMembership: $newMembership);
    }

    private function request(PaymentMethod $paymentMethod, ?string $mandateReference): CreateMemberRequest
    {
        return new CreateMemberRequest(
            memberNumber: null,
            primaryMemberNumber: null,
            salutation: Salutation::Diverse,
            lastName: 'Muster',
            firstName: 'Max',
            birthDate: new \DateTimeImmutable('1990-01-01'),
            street: 'Kirchanger 14',
            postalCode: '14822',
            city: 'Borkheide',
            email: null,
            phone: null,
            familyRole: FamilyRole::None,
            joinedAt: new \DateTimeImmutable('2026-11-30'),
            leftAt: null,
            function: MemberFunction::Member,
            accountHolder: 'Max Muster',
            iban: 'DE89370400440532013000',
            bankName: null,
            mandateReference: $mandateReference,
            paymentMethod: $paymentMethod,
            paymentInterval: PaymentInterval::Yearly,
            paymentDay: PaymentDay::First,
            payerType: PayerType::SelfPayer,
            payerMemberId: null,
            payerMemberNumber: null,
            nextBookingMonth: null,
            nextBookingYear: null,
        );
    }
}
