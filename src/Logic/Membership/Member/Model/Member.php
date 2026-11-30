<?php

namespace App\Logic\Membership\Member\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;
use App\Logic\Common\Iban;
use App\Logic\Membership\ContributionRate\Model\ContributionCategory;
use App\Logic\Membership\PaymentInterval;

readonly class Member
{
    /**
     * @param list<Remark> $remarks
     * @param list<ContributionCharge> $oneTimeCharges
     */
    public function __construct(
        public string $id,
        public string $memberNumber,
        public string $primaryMemberNumber,
        public Salutation $salutation,
        public string $lastName,
        public string $firstName,
        public \DateTimeImmutable $birthDate,
        public string $street,
        public string $postalCode,
        public string $city,
        public ?string $email,
        public ?string $phone,
        public FamilyRole $familyRole,
        public \DateTimeImmutable $joinedAt,
        public ?\DateTimeImmutable $leftAt,
        public MemberFunction $function,
        public ?string $accountHolder,
        public ?string $iban,
        public ?string $bankName,
        public ?string $mandateReference,
        public PaymentMethod $paymentMethod,
        public PaymentInterval $paymentInterval,
        public PaymentDay $paymentDay,
        public PayerType $payerType,
        public ?string $payerMemberId,
        /** Nur für Selbstzahler — wer über ein anderes Mitglied zahlt, hat keine eigene Buchung (siehe `MemberModelFactory`). */
        public ?int $nextBookingMonth,
        public ?int $nextBookingYear,
        public ?ContributionCategory $contributionCategory,
        public ?int $contributionAmountCents,
        public ?int $workAssignmentSurchargeCents,
        public array $remarks,
        public array $oneTimeCharges,
        public int $version,
        /**
         * Vorstandsmitglieder sind laut Satzung beitragsfrei (siehe MemberContributionCalculator).
         * Ist dieses Feld false, werden Konto-, Bank- und Zahlungsdaten in der Oberfläche gesperrt
         * und der Beitrag wird unabhängig von Kategorie/Alter mit 0 € berechnet.
         */
        public bool $contributionLiable = true,
        /** Beginn/Ende der Gültigkeit des SEPA-Mandats (aus dem Sage-GS-Bestand übernommen: MANDATABDATUM/MANDATBISDATUM). */
        public ?\DateTimeImmutable $mandateValidFrom = null,
        public ?\DateTimeImmutable $mandateValidUntil = null,
        /**
         * Ob das Mitglied dem Erhalt von Vereinsinformationen per E-Mail zugestimmt hat — zunächst
         * aus dem Häkchen im Mitgliedsantrag übernommen (siehe `ReleaseMembershipApplicationUseCase`),
         * per Doppel-Opt-in nachträglich bestätigbar (siehe `SendMemberEmailConsentRequestUseCase`,
         * `ConfirmMemberEmailConsentUseCase`).
         */
        public bool $emailConsent = false,
        /**
         * Beitragsjahr, für das Kategorie und Beträge zuletzt berechnet wurden (Stichtag 31.12., siehe
         * `MemberContributionCalculator`). Eine Beitragslastschrift für ein Jahr setzt voraus, dass
         * der Beitrag für genau dieses Jahr berechnet ist (siehe `PayerDirectDebitPlanner`).
         */
        public ?int $contributionYear = null,
    ) {
        if (trim($this->memberNumber) === '') {
            throw new BusinessRuleViolationException('Die Mitgliedsnummer ist erforderlich.');
        }
        if (trim($this->primaryMemberNumber) === '') {
            throw new BusinessRuleViolationException('Die Hauptnummer ist erforderlich.');
        }
        if (trim($this->lastName) === '' || trim($this->firstName) === '') {
            throw new BusinessRuleViolationException('Vor- und Nachname sind erforderlich.');
        }
        if (trim($this->street) === '' || trim($this->city) === '') {
            throw new BusinessRuleViolationException('Straße und Ort sind erforderlich.');
        }
        if (preg_match('/^\d{5}$/', $this->postalCode) !== 1) {
            throw new BusinessRuleViolationException('Die Postleitzahl muss aus fünf Ziffern bestehen.');
        }
        if ($this->birthDate > new \DateTimeImmutable('today')) {
            throw new BusinessRuleViolationException('Das Geburtsdatum darf nicht in der Zukunft liegen.');
        }
        if ($this->email !== null && filter_var($this->email, FILTER_VALIDATE_EMAIL) === false) {
            throw new BusinessRuleViolationException('Die E-Mail-Adresse ist ungültig.');
        }
        if ($this->leftAt !== null && $this->leftAt < $this->joinedAt) {
            throw new BusinessRuleViolationException('Das Austrittsdatum darf nicht vor dem Eintrittsdatum liegen.');
        }
        // Kontodaten (Kontoinhaber, IBAN) sind nur für Selbstzahler mit SEPA-Lastschrift
        // zwingend erforderlich. Die Mandatsreferenz nicht: Ein neues Mitglied hat noch kein
        // Mandat, es wird erst über „Mandat erzeugen“ angelegt (siehe `CreateMemberMandateUseCase`);
        // bis dahin sperrt der Lastschrift-Export (siehe `PayerDirectDebitPlanner`). Bei Überweisung oder Barzahlung braucht auch ein Selbstzahler keine
        // eigene Bankverbindung. Ein Mitglied, für das ein anderes Mitglied zahlt, braucht
        // ohnehin keine eigene Bankverbindung. Ist trotzdem eine IBAN hinterlegt (z. B.
        // historisch), wird ihr Format dennoch geprüft.
        if ($this->contributionLiable && $this->payerType === PayerType::SelfPayer && $this->paymentMethod === PaymentMethod::SepaDirectDebit) {
            if ($this->accountHolder === null || trim($this->accountHolder) === '') {
                throw new BusinessRuleViolationException('Der Kontoinhaber ist für einen Selbstzahler mit SEPA-Lastschrift erforderlich.');
            }
            if ($this->iban === null || !$this->isValidIban($this->iban)) {
                throw new BusinessRuleViolationException('Die IBAN ist für einen Selbstzahler mit SEPA-Lastschrift erforderlich und muss gültig sein.');
            }
        } elseif ($this->iban !== null && trim($this->iban) !== '' && !$this->isValidIban($this->iban)) {
            throw new BusinessRuleViolationException('Die IBAN ist ungültig.');
        }
        if ($this->payerType === PayerType::OtherMember && $this->payerMemberId === null) {
            throw new BusinessRuleViolationException('Bei einem abweichenden Zahler muss das zahlende Mitglied angegeben werden.');
        }
        if ($this->payerType === PayerType::SelfPayer && $this->payerMemberId !== null) {
            throw new BusinessRuleViolationException('Ein Selbstzahler kann kein abweichendes zahlendes Mitglied haben.');
        }
        if ($this->payerMemberId === $this->id) {
            throw new BusinessRuleViolationException('Ein Mitglied kann nicht sein eigener abweichender Zahler sein.');
        }
        if ($this->nextBookingMonth !== null && ($this->nextBookingMonth < 1 || $this->nextBookingMonth > 12)) {
            throw new BusinessRuleViolationException('Der Monat der nächsten Buchung muss zwischen 1 und 12 liegen.');
        }
        if ($this->mandateValidFrom !== null && $this->mandateValidUntil !== null && $this->mandateValidUntil < $this->mandateValidFrom) {
            throw new BusinessRuleViolationException('Das Mandat kann nicht vor seinem Beginn enden.');
        }
    }

    /**
     * „Beitragsalter“: Laut Beitragsordnung zählt für den Beitrag das Alter, das im Beitragsjahr
     * erreicht wird (Stichtag 31.12.) — wer im laufenden Jahr noch Geburtstag hat, gilt also
     * bereits ab Jahresbeginn als ein Jahr älter.
     */
    public function contributionAge(int $year): int
    {
        return $year - (int) $this->birthDate->format('Y');
    }

    /**
     * Tatsächliches Alter in vollen Jahren zum angegebenen Zeitpunkt — im Unterschied zu
     * `contributionAge()` zählt hier erst der Geburtstag selbst.
     */
    public function ageAt(\DateTimeImmutable $at): int
    {
        return $this->birthDate->diff($at)->y;
    }

    /**
     * Ob das Austrittsdatum bereits erreicht ist (heute oder in der Vergangenheit liegt).
     */
    public function hasLeft(\DateTimeImmutable $at): bool
    {
        return $this->leftAt !== null && $this->leftAt <= $at;
    }

    /**
     * Ob das Mitglied zum angegebenen Zeitpunkt aktiv ist: ohne Austrittsdatum, oder mit einem
     * Austrittsdatum, das noch nicht erreicht ist. Es gibt kein eigenständig gesetztes Aktiv-Flag
     * mehr — der Status ergibt sich ausschließlich aus Eintritts-/Austrittsdatum.
     */
    public function isActive(\DateTimeImmutable $at): bool
    {
        return !$this->hasLeft($at);
    }

    public function withContribution(?ContributionCategory $category, ?int $amountCents, ?int $workAssignmentSurchargeCents, int $year): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $category,
            contributionAmountCents: $amountCents,
            workAssignmentSurchargeCents: $workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $year,
        );
    }

    /**
     * Wechselt die Familienzugehörigkeit — insbesondere für den automatischen Übergang „Kind" →
     * „Einzelperson" (`FamilyRole::None`), sobald ein Kind laut Beitragsordnung nach Vollendung des
     * 21. Lebensjahres aus der Familien-Kinderpreisung herausgewachsen ist (siehe
     * `MemberContributionCalculator::resolveHouseholdRoles()`, angewendet bei jeder Neuberechnung).
     */
    public function withFamilyRole(FamilyRole $familyRole): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withOneTimeCharge(ContributionCharge $charge): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: [...$this->oneTimeCharges, $charge],
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withContributionLiable(bool $contributionLiable): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withRemark(Remark $remark): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: [...$this->remarks, $remark],
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /**
     * Ob für dieses Mitglied ein erstes SEPA-Mandat erzeugt werden kann: Selbstzahler mit Zahlart
     * SEPA-Lastschrift und hinterlegter IBAN, für den noch keines hinterlegt ist.
     */
    public function needsFirstMandate(): bool
    {
        return $this->firstMandateObstacle() === null;
    }

    /**
     * Erstes SEPA-Mandat: Referenz „WV-<Mitgliedsnummer>-00001“ — angelehnt an den bisherigen
     * Sage-Bestand, dessen Mandate unverändert bleiben. Mandatsdatum ist das Eintrittsdatum (beim
     * Mitgliedsantrag die Annahme des Antrags, mit dem die SEPA-Ermächtigung erteilt wurde), sofern
     * nicht schon ein „Gültig von“ eingetragen ist.
     */
    public function withFirstMandate(): self
    {
        $obstacle = $this->firstMandateObstacle();
        if ($obstacle !== null) {
            throw new BusinessRuleViolationException($obstacle);
        }

        return $this->withMandate(
            sprintf('WV-%s-%05d', $this->memberNumber, 1),
            $this->mandateValidFrom ?? $this->joinedAt,
            $this->mandateValidUntil,
        );
    }

    private function firstMandateObstacle(): ?string
    {
        if ($this->payerType !== PayerType::SelfPayer || $this->paymentMethod !== PaymentMethod::SepaDirectDebit) {
            return 'Ein SEPA-Mandat gibt es nur für Selbstzahler mit Zahlart SEPA-Lastschrift.';
        }
        if ($this->mandateReference !== null && trim($this->mandateReference) !== '') {
            return 'Für dieses Mitglied ist bereits ein SEPA-Mandat hinterlegt.';
        }
        if ($this->iban === null || trim($this->iban) === '') {
            return 'Für ein SEPA-Mandat muss eine IBAN hinterlegt sein.';
        }

        return null;
    }

    /**
     * Für den nachträglichen Übernahme der Sage-GS-Mandatsdaten (Mandatsreferenz sowie
     * Gültigkeit von/bis) auf bereits importierte Mitglieder, ohne die übrigen Felder anzufassen.
     */
    public function withMandate(?string $mandateReference, ?\DateTimeImmutable $validFrom, ?\DateTimeImmutable $validUntil): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $validFrom,
            mandateValidUntil: $validUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withEmailConsent(bool $emailConsent): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /** Nach einem Lastschrift-Export rückt die nächste Buchung vor (siehe `DirectDebitBookkeeper`). */
    public function withNextBooking(?int $month, ?int $year): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $month,
            nextBookingYear: $year,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /**
     * Für „Meine Mitgliedschaft" (Selbstauskunft, siehe `UpdateMemberSelfServiceContactUseCase"):
     * Vor- und Nachname, Anschrift und Kontaktdaten können vom Mitglied selbst gepflegt werden —
     * bewusst ohne Bankdaten, Vereins- oder Beitragsdaten, die bleiben admin-only.
     */
    public function withContactInfo(string $firstName, string $lastName, string $street, string $postalCode, string $city, ?string $phone, ?string $email): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $lastName,
            firstName: $firstName,
            birthDate: $this->birthDate,
            street: $street,
            postalCode: $postalCode,
            city: $city,
            email: $email,
            phone: $phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /**
     * Für die „Für die ganze Familie übernehmen"-Option beim Adressändern in „Meine Mitgliedschaft"
     * (siehe `UpdateMemberSelfServiceContactUseCase`): nur die Anschrift der übrigen
     * Haushaltsmitglieder, ohne deren Name/Kontaktdaten anzufassen.
     */
    public function withAddress(string $street, string $postalCode, string $city): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $street,
            postalCode: $postalCode,
            city: $city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withSalutation(Salutation $salutation): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /**
     * Bankverbindung ändern, z. B. aus einem Mitgliedsantrag mit neuer SEPA-Ermächtigung (siehe
     * `MergeMembershipApplicationUseCase`). Ändert sich die IBAN, gilt das bisherige Mandat nicht mehr
     * und wird entfernt; bis „Mandat erzeugen“ sperrt der Lastschrift-Export (siehe `PayerDirectDebitPlanner`).
     */
    public function withBankAccount(string $accountHolder, string $iban, ?string $bankName): self
    {
        $keepsMandate = $this->iban !== null && Iban::normalize($this->iban) === Iban::normalize($iban);

        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $accountHolder,
            iban: $iban,
            bankName: $bankName,
            mandateReference: $keepsMandate ? $this->mandateReference : null,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $keepsMandate ? $this->mandateValidFrom : null,
            mandateValidUntil: $keepsMandate ? $this->mandateValidUntil : null,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withLeftAt(\DateTimeImmutable $leftAt): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /**
     * Übernimmt E-Mail-Adresse und Telefonnummer von `$previous` (beim Löschen eines Mitglieds, siehe
     * `DeleteMemberUseCase`), aber nur in Felder, die hier noch leer sind — eigene Kontaktdaten werden
     * nie überschrieben. Mit der E-Mail-Adresse geht auch deren E-Mail-Einwilligung über, da sie an
     * der Adresse hängt.
     */
    public function takingOverContactFrom(self $previous): self
    {
        $takesEmail = ($this->email ?? '') === '' && ($previous->email ?? '') !== '';
        $takesPhone = ($this->phone ?? '') === '' && ($previous->phone ?? '') !== '';
        if (!$takesEmail && !$takesPhone) {
            return $this;
        }
        $updated = $this->withContactInfo(
            firstName: $this->firstName,
            lastName: $this->lastName,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            phone: $takesPhone ? $previous->phone : $this->phone,
            email: $takesEmail ? $previous->email : $this->email,
        );

        return $takesEmail ? $updated->withEmailConsent($previous->emailConsent) : $updated;
    }

    public function hasContactInfo(): bool
    {
        return ($this->email ?? '') !== '' || ($this->phone ?? '') !== '';
    }

    /**
     * Übernimmt die Rolle des Zahlers von `$previousPayer` (siehe `PayerTransfer`): Bankverbindung,
     * SEPA-Mandat, Zahlart, Zahlintervall, Zahltag und nächste Buchung gehen unverändert über. Das
     * Mandat bleibt gültig, weil es an Kontoinhaber und Konto hängt, nicht am Mitglied.
     */
    public function takingOverPaymentFrom(self $previousPayer): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $previousPayer->accountHolder,
            iban: $previousPayer->iban,
            bankName: $previousPayer->bankName,
            mandateReference: $previousPayer->mandateReference,
            paymentMethod: $previousPayer->paymentMethod,
            paymentInterval: $previousPayer->paymentInterval,
            paymentDay: $previousPayer->paymentDay,
            payerType: PayerType::SelfPayer,
            payerMemberId: null,
            nextBookingMonth: $previousPayer->nextBookingMonth,
            nextBookingYear: $previousPayer->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $previousPayer->mandateValidFrom,
            mandateValidUntil: $previousPayer->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    /**
     * Zahlt künftig über ein anderes Mitglied — eigene Bankverbindung, Mandat und nächste Buchung
     * entfallen wie beim Speichern mit abweichendem Zahler (siehe `MemberModelFactory`).
     */
    public function payingThrough(string $payerMemberId): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $this->primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $this->familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: null,
            iban: null,
            bankName: null,
            mandateReference: null,
            paymentMethod: PaymentMethod::NotSpecified,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: PayerType::OtherMember,
            payerMemberId: $payerMemberId,
            nextBookingMonth: null,
            nextBookingYear: null,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: null,
            mandateValidUntil: null,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    public function withHousehold(string $primaryMemberNumber, FamilyRole $familyRole): self
    {
        return new self(
            id: $this->id,
            memberNumber: $this->memberNumber,
            primaryMemberNumber: $primaryMemberNumber,
            salutation: $this->salutation,
            lastName: $this->lastName,
            firstName: $this->firstName,
            birthDate: $this->birthDate,
            street: $this->street,
            postalCode: $this->postalCode,
            city: $this->city,
            email: $this->email,
            phone: $this->phone,
            familyRole: $familyRole,
            joinedAt: $this->joinedAt,
            leftAt: $this->leftAt,
            function: $this->function,
            accountHolder: $this->accountHolder,
            iban: $this->iban,
            bankName: $this->bankName,
            mandateReference: $this->mandateReference,
            paymentMethod: $this->paymentMethod,
            paymentInterval: $this->paymentInterval,
            paymentDay: $this->paymentDay,
            payerType: $this->payerType,
            payerMemberId: $this->payerMemberId,
            nextBookingMonth: $this->nextBookingMonth,
            nextBookingYear: $this->nextBookingYear,
            contributionCategory: $this->contributionCategory,
            contributionAmountCents: $this->contributionAmountCents,
            workAssignmentSurchargeCents: $this->workAssignmentSurchargeCents,
            remarks: $this->remarks,
            oneTimeCharges: $this->oneTimeCharges,
            version: $this->version,
            contributionLiable: $this->contributionLiable,
            mandateValidFrom: $this->mandateValidFrom,
            mandateValidUntil: $this->mandateValidUntil,
            emailConsent: $this->emailConsent,
            contributionYear: $this->contributionYear,
        );
    }

    private function isValidIban(string $iban): bool
    {
        return Iban::isValid($iban);
    }
}
