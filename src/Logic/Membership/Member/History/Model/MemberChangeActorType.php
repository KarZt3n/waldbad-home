<?php

namespace App\Logic\Membership\Member\History\Model;

enum MemberChangeActorType: string
{
    /** Angemeldeter Benutzer der Verwaltung. */
    case User = 'user';
    /** Das Mitglied selbst über einen öffentlichen Zugang (z. B. „Meine Mitgliedschaft“, Bestätigungslink). */
    case Member = 'member';
    /** Ohne angemeldeten Benutzer, z. B. ein Konsolenkommando. */
    case System = 'system';
}
