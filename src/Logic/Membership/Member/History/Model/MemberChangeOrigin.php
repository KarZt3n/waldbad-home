<?php

namespace App\Logic\Membership\Member\History\Model;

/**
 * Wer (`actor`) über welche Funktion (`action`, unbekannt = null) eine Änderung auslöst.
 */
readonly class MemberChangeOrigin
{
    public function __construct(
        public MemberChangeActor $actor,
        public ?MemberChangeAction $action,
    ) {
    }
}
