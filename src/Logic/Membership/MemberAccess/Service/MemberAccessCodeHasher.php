<?php

namespace App\Logic\Membership\MemberAccess\Service;

/**
 * Hashing für den per Mail verschickten Zugangscode (siehe `MemberAccessToken::$codeHash`,
 * `AccessCodeGeneratorInterface`) — wie beim PIN-Schutz (`PinHasher`) ein langsames
 * `password_hash`, da der sechsstellige Code (anders als der Token selbst) wenig Entropie hat und
 * daher gegen Offline-Brute-Force auf die Datenbank geschützt werden muss.
 */
readonly class MemberAccessCodeHasher
{
    /** Vergleichswert für unbekannte Tokens, damit die Antwortzeit nicht verrät, ob ein Token existiert. */
    private const string DUMMY_HASH = '$2y$12$rIIdYp2pRa7OutAnJNsizulIS/uVU55TjtNRY4GQ5rHpbnpkDZ9LW';

    public function hash(string $code): string
    {
        return password_hash($code, PASSWORD_DEFAULT);
    }

    public function verify(string $code, string $hash): bool
    {
        return password_verify($code, $hash);
    }

    public function verifyAgainstDummy(string $code): void
    {
        password_verify($code, self::DUMMY_HASH);
    }
}
