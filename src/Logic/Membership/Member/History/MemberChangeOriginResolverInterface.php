<?php

namespace App\Logic\Membership\Member\History;

use App\Logic\Membership\Member\History\Model\MemberChangeOrigin;

/**
 * Wer die laufende Änderung über welche Funktion auslöst — die Antwort hängt vom Eintrittspunkt ab
 * (Route, Konsolenbefehl, Anmeldung) und wird daher außerhalb der Logic Layer ermittelt.
 */
interface MemberChangeOriginResolverInterface
{
    public function current(): MemberChangeOrigin;
}
