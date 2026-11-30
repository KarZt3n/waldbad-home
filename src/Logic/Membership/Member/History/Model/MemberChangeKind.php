<?php

namespace App\Logic\Membership\Member\History\Model;

enum MemberChangeKind: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    /** Überschrieben bzw. angelegt durch die Wiederherstellung aus einem vollständigen Export. */
    case Restored = 'restored';
}
