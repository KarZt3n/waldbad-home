<?php

namespace App\Logic\Membership\MemberAccess\Manager;

use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;

interface MemberAccessTokenManagerInterface
{
    public function findByHash(string $tokenHash): ?MemberAccessToken;

    public function findBySessionHash(string $sessionHash): ?MemberAccessToken;

    public function save(MemberAccessToken $token): MemberAccessToken;

    /**
     * Meldet den Zugang einmalig an (siehe `MemberAccessToken`); `false`, wenn er inzwischen schon
     * angemeldet wurde.
     */
    public function authenticate(string $id, string $sessionHash, \DateTimeImmutable $expiresAt): bool;

    /** Beendet den Zugang (Abmelden). */
    public function delete(string $id): void;

    /**
     * Entfernt alle noch nicht angemeldeten Zugänge dieser Adresse, damit nur der neueste Code gilt;
     * laufende Sitzungen bleiben bestehen.
     */
    public function deletePendingForEmail(string $email): void;

    /** Zählt einen falschen Code für diesen Zugang (siehe `MemberAccessToken::isLocked()`). */
    public function recordFailedAttempt(string $id): void;

    /** Bindet alle Zugänge eines Haushalts an dessen neue Hauptnummer (Zahler-Übertragung, siehe `PayerTransfer`). */
    public function reassignHousehold(string $fromPrimaryMemberNumber, string $toPrimaryMemberNumber): void;
}
