<?php

namespace App\Logic\IdentityAccess\LoginToken\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;

/**
 * Eine Anmeldung für das Redaktions-Backend per Einmalcode (siehe `RequestLoginUseCase`,
 * `IssueLoginCodeUseCase`, `RedeemLoginTokenUseCase`) — nach Vorbild von
 * `App\Logic\Membership\MemberAccess\Model\MemberAccessToken`.
 *
 * Den Token erhält ausschließlich der anfragende Browser, den sechsstelligen Code (`$codeHash`)
 * ausschließlich das Postfach. Nur beides zusammen meldet an: Wer nur die Mail mitliest, kommt so
 * ebenso wenig hinein wie jemand, der nur die Anfrage abschickt. Nach `MAX_FAILED_ATTEMPTS` falschen
 * Codes ist die Anmeldung gesperrt, weil der Code wenig Entropie hat (deshalb auch langsam gehasht,
 * siehe `AccessCodeHasher`). Einmal verwendbar (`$consumedAt`), da das Einlösen eine volle
 * Redaktions-Sitzung eröffnet; eine neue Anfrage verbraucht alle noch offenen derselben Adresse.
 *
 * Der Token wird nur als SHA-256-Hash gespeichert (hochentropisch, per exaktem Hash nachschlagbar).
 */
readonly class LoginToken
{
    public const int MAX_FAILED_ATTEMPTS = 5;
    public const int VALIDITY_MINUTES = 10;

    public function __construct(
        public string $id,
        public string $email,
        public string $tokenHash,
        public \DateTimeImmutable $expiresAt,
        public string $codeHash,
        public int $failedAttempts = 0,
        public ?\DateTimeImmutable $consumedAt = null,
    ) {
        if (trim($this->email) === '' || filter_var($this->email, FILTER_VALIDATE_EMAIL) === false) {
            throw new BusinessRuleViolationException('Die E-Mail-Adresse ist ungültig.');
        }
        if (trim($this->tokenHash) === '') {
            throw new BusinessRuleViolationException('Der Token-Hash ist erforderlich.');
        }
        if (trim($this->codeHash) === '') {
            throw new BusinessRuleViolationException('Der Code-Hash ist erforderlich.');
        }
        if ($this->failedAttempts < 0) {
            throw new BusinessRuleViolationException('Die Zahl der Fehlversuche darf nicht negativ sein.');
        }
    }

    public function isExpired(\DateTimeImmutable $at): bool
    {
        return $at >= $this->expiresAt;
    }

    public function isConsumed(): bool
    {
        return $this->consumedAt !== null;
    }

    public function isLocked(): bool
    {
        return $this->failedAttempts >= self::MAX_FAILED_ATTEMPTS;
    }
}
