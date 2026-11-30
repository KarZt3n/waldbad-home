<?php

namespace App\Logic\Membership\Member\History\Manager;

use App\Logic\Membership\Member\History\Model\MemberChange;

/**
 * Nur lesend: Einträge entstehen ausschließlich zusammen mit dem Speichern des Mitglieds (siehe
 * `MemberManager`), damit keine Änderung ohne Eintrag gespeichert wird und umgekehrt.
 */
interface MemberChangeManagerInterface
{
    /**
     * @return list<MemberChange> neueste zuerst
     */
    public function findByMemberId(string $memberId): array;
}
