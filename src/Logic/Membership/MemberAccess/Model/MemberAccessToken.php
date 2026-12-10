<?php

namespace App\Logic\Membership\MemberAccess\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;

/**
 * Ein zeitlich begrenzter Zugang zu „Meine Mitgliedschaft“ — die Kombination aus E-Mail-Adresse und
 * Geburtsdatum identifiziert bei der Anfrage genau ein Mitglied; der Zugang wird an dessen
 * Zahlergruppe (`$payerMemberId`) bzw. Haushalt (`$primaryMemberNumber`) gebunden.
 *
 * Zwei Phasen:
 * 1. Anfrage (`RequestMemberAccessUseCase`): Den Token erhält ausschließlich der anfragende Browser,
 *    den sechsstelligen Code (`$codeHash`) ausschließlich das Postfach. Nur beides zusammen meldet an
 *    (`VerifyMemberAccessCodeUseCase`) — wer nur die Mail mitliest, kommt so ebenso wenig hinein wie
 *    jemand, der nur die Anfrage abschickt. Nach `MAX_FAILED_ATTEMPTS` falschen Codes ist der Zugang
 *    gesperrt, weil der Code wenig Entropie hat (deshalb auch langsam gehasht, `MemberAccessCodeHasher`).
 * 2. Sitzung: Mit dem richtigen Code wird der Zugang einmalig angemeldet (`$sessionHash`, eigenes
 *    Geheimnis im httpOnly-Cookie, `$expiresAt` neu gesetzt). Ab dann prüfen alle Aufrufe nur noch die
 *    Sitzung (`ResolveMemberAccessSessionUseCase`); Token und Code lassen sich nicht erneut einlösen.
 *
 * Token und Sitzung werden nur als SHA-256-Hash gespeichert (hochentropisch, per exaktem Hash
 * nachschlagbar).
 */
readonly class MemberAccessToken
{
    public const int MAX_FAILED_ATTEMPTS = 5;

    public function __construct(
        public string $id,
        public string $email,
        public string $tokenHash,
        public \DateTimeImmutable $expiresAt,
        public string $primaryMemberNumber,
        public string $codeHash,
        /**
         * Der Zahler, dessen Mitglieder der Zugang zeigt (er selbst und alle, für die er zahlt, siehe
         * `MemberPayerGroupResolver`). Null nur bei Tokens von vor dieser Einschränkung — dann gilt
         * weiter der ganze Haushalt.
         */
        public ?string $payerMemberId = null,
        public int $failedAttempts = 0,
        public ?string $sessionHash = null,
    ) {
        if (trim($this->email) === '' || filter_var($this->email, FILTER_VALIDATE_EMAIL) === false) {
            throw new BusinessRuleViolationException('Die E-Mail-Adresse ist ungültig.');
        }
        if (trim($this->tokenHash) === '') {
            throw new BusinessRuleViolationException('Der Token-Hash ist erforderlich.');
        }
        if (trim($this->primaryMemberNumber) === '') {
            throw new BusinessRuleViolationException('Die Hauptnummer ist erforderlich.');
        }
        if (trim($this->codeHash) === '') {
            throw new BusinessRuleViolationException('Der Code-Hash ist erforderlich.');
        }
        if ($this->sessionHash !== null && trim($this->sessionHash) === '') {
            throw new BusinessRuleViolationException('Der Sitzungs-Hash darf nicht leer sein.');
        }
        if ($this->failedAttempts < 0) {
            throw new BusinessRuleViolationException('Die Zahl der Fehlversuche darf nicht negativ sein.');
        }
    }

    public function isExpired(\DateTimeImmutable $at): bool
    {
        return $at >= $this->expiresAt;
    }

    public function isLocked(): bool
    {
        return $this->failedAttempts >= self::MAX_FAILED_ATTEMPTS;
    }

    public function isAuthenticated(): bool
    {
        return $this->sessionHash !== null;
    }
}
