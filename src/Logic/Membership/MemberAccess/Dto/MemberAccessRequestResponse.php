<?php

namespace App\Logic\Membership\MemberAccess\Dto;

/**
 * Antwort auf eine Zugangsanfrage für „Meine Mitgliedschaft“ (siehe `RequestMemberAccessUseCase`):
 * der Token für den anfragenden Browser — auch dann, wenn die Angaben zu keinem Mitglied passen,
 * damit die Antwort nichts darüber verrät.
 */
readonly class MemberAccessRequestResponse
{
    public function __construct(
        public string $accessToken,
        public int $validMinutes,
    ) {
    }
}
