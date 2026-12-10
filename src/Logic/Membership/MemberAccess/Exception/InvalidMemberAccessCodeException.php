<?php

namespace App\Logic\Membership\MemberAccess\Exception;

use App\Logic\Common\Exception\AccessDeniedException;

/**
 * Anmeldung mit Token und Code (siehe `VerifyMemberAccessCodeUseCase`) gescheitert: Token unbekannt,
 * abgelaufen, gesperrt oder schon verwendet, oder der Code passt nicht — bewusst eine einzige
 * Meldung, damit nicht erkennbar ist, ob zu den Angaben der Anfrage überhaupt ein Zugang besteht.
 */
final class InvalidMemberAccessCodeException extends AccessDeniedException
{
    public function __construct()
    {
        parent::__construct('Der Code ist falsch oder abgelaufen. Prüfe die Eingabe oder fordere einen neuen Code an.');
    }
}
