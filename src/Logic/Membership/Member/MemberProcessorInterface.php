<?php

namespace App\Logic\Membership\Member;

use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\Model\Member;
use App\Logic\Membership\Member\Model\MemberSnapshot;

/**
 * Die übergebenen Historieneinträge (siehe `MemberChange`) werden im selben Schreibvorgang wie die
 * Mitglieder gespeichert: Scheitert das Speichern, entsteht auch kein Eintrag.
 */
interface MemberProcessorInterface
{
    public function save(Member $member, ?MemberChange $change = null): Member;

    /**
     * Speichert alle Mitglieder in einem gemeinsamen Schreibvorgang — entweder alle oder keines.
     *
     * @param list<Member> $members
     * @param list<MemberChange> $changes
     */
    public function saveAll(array $members, array $changes = []): void;

    public function delete(string $id, ?MemberChange $change = null): void;

    /**
     * Markiert alle Mitglieder in einem gemeinsamen Schreibvorgang als gelöscht — entweder alle oder keines.
     *
     * @param list<string> $ids
     * @param list<MemberChange> $changes
     */
    public function deleteAll(array $ids, array $changes = []): void;

    /**
     * Schreibt die Mitglieder exakt so, wie übergeben (IDs, Bemerkungen, Gebühren, Zeitstempel,
     * Soft-Delete) — in einem gemeinsamen Schreibvorgang, entweder alle oder keines.
     *
     * @param list<MemberSnapshot> $snapshots
     * @param list<MemberChange> $changes
     */
    public function restoreAll(array $snapshots, array $changes = []): void;
}
