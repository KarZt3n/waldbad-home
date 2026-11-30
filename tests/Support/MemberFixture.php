<?php

namespace App\Tests\Support;

use App\Logic\Membership\Member\Model\{ContributionCharge, FamilyRole, Member, MemberFunction, PayerType, PaymentDay, PaymentMethod, Remark, Salutation};
use App\Logic\Membership\PaymentInterval;

final class MemberFixture
{
    /**
     * @param list<Remark> $remarks
     * @param list<ContributionCharge> $oneTimeCharges
     */
    public static function member(
        string $id = 'member-1',
        string $memberNumber = 'Bad-00001',
        string $city = 'Borkheide',
        ?string $email = null,
        PayerType $payerType = PayerType::SelfPayer,
        ?string $payerMemberId = null,
        array $remarks = [],
        array $oneTimeCharges = [],
        int $version = 1,
        bool $emailConsent = false,
        string $joinedAt = '2020-01-01',
    ): Member {
        $selfPayer = $payerType === PayerType::SelfPayer;

        return new Member(
            id: $id,
            memberNumber: $memberNumber,
            primaryMemberNumber: $memberNumber,
            salutation: Salutation::Diverse,
            lastName: 'Muster',
            firstName: 'Max',
            birthDate: new \DateTimeImmutable('1990-01-01'),
            street: 'Kirchanger 14',
            postalCode: '14822',
            city: $city,
            email: $email,
            phone: null,
            familyRole: FamilyRole::None,
            joinedAt: new \DateTimeImmutable($joinedAt),
            leftAt: null,
            function: MemberFunction::Member,
            accountHolder: $selfPayer ? 'Max Muster' : null,
            iban: $selfPayer ? 'DE89370400440532013000' : null,
            bankName: null,
            mandateReference: $selfPayer ? $memberNumber : null,
            paymentMethod: $selfPayer ? PaymentMethod::SepaDirectDebit : PaymentMethod::NotSpecified,
            paymentInterval: PaymentInterval::Yearly,
            paymentDay: PaymentDay::First,
            payerType: $payerType,
            payerMemberId: $payerMemberId,
            nextBookingMonth: $selfPayer ? 3 : null,
            nextBookingYear: $selfPayer ? 2027 : null,
            contributionCategory: null,
            contributionAmountCents: null,
            workAssignmentSurchargeCents: null,
            remarks: $remarks,
            oneTimeCharges: $oneTimeCharges,
            version: $version,
            emailConsent: $emailConsent,
        );
    }
}
