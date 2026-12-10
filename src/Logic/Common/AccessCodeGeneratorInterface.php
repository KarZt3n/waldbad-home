<?php

namespace App\Logic\Common;

/**
 * Erzeugt einen kurzen, von Hand abtippbaren Einmalcode für die Mail (im Unterschied zu
 * `SecureTokenGeneratorInterface`, das ein hochentropisches Geheimnis erzeugt) — siehe
 * `MemberAccessToken`: Der Code allein nützt nichts, er gilt nur zusammen mit dem Token, den nur
 * der anfragende Browser kennt.
 */
interface AccessCodeGeneratorInterface
{
    public function generate(): string;
}
