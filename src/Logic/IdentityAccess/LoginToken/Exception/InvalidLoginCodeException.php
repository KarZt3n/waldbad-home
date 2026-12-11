<?php

namespace App\Logic\IdentityAccess\LoginToken\Exception;

use App\Logic\Common\Exception\UnauthenticatedException;

/**
 * Anmeldung mit Token und Code (siehe `RedeemLoginTokenUseCase`) gescheitert: Token unbekannt,
 * abgelaufen, gesperrt oder schon verwendet, oder der Code passt nicht — bewusst eine einzige
 * Meldung für alle Fälle (vgl. `InvalidMemberAccessCodeException`).
 */
final class InvalidLoginCodeException extends UnauthenticatedException
{
    public function __construct()
    {
        parent::__construct('Der Code ist falsch oder abgelaufen. Prüfe die Eingabe oder fordere einen neuen Code an.');
    }
}
