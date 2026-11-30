<?php

namespace App\Logic\Membership\Member\History\Model;

/**
 * Ein geändertes Feld eines Mitglieds. `field` ist der Name der Eigenschaft im `Member`-Model, die
 * Werte sind als Text festgehalten (Datum `Y-m-d`, Aufzählungen mit ihrem gespeicherten Wert,
 * Wahrheitswerte als `true`/`false`, Beträge in Cent) — so bleibt ein Eintrag lesbar, auch wenn sich
 * das Model später ändert.
 */
readonly class MemberFieldChange
{
    public function __construct(
        public string $field,
        public ?string $oldValue,
        public ?string $newValue,
    ) {
    }
}
