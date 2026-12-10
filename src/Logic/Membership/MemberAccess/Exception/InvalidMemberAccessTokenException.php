<?php

namespace App\Logic\Membership\MemberAccess\Exception;

use App\Logic\Common\Exception\AccessDeniedException;

/**
 * Keine gültige Anmeldung für „Meine Mitgliedschaft“: Die Sitzung fehlt, ist abgelaufen oder
 * beendet, es gibt keine aktiven Mitglieder mehr zum Zugang, oder das angesprochene Mitglied gehört
 * nicht dazu — bewusst eine einzige, nichtssagende Meldung für alle Fälle.
 */
final class InvalidMemberAccessTokenException extends AccessDeniedException
{
    public function __construct()
    {
        parent::__construct('Deine Anmeldung ist abgelaufen oder ungültig. Bitte melde dich erneut an.');
    }
}
