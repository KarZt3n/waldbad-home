<?php

namespace App\Logic\Common;

/**
 * Hashing für per Mail verschickte Einmalcodes (siehe `AccessCodeGeneratorInterface`, genutzt von
 * `MemberAccessToken::$codeHash` und `LoginToken::$codeHash`) — wie beim PIN-Schutz (`PinHasher`) ein langsames
 * `password_hash`, da der sechsstellige Code (anders als der Token selbst) wenig Entropie hat und
 * daher gegen Offline-Brute-Force auf die Datenbank geschützt werden muss.
 */
readonly class AccessCodeHasher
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
