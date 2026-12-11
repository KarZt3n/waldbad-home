<?php

namespace App\Logic\IdentityAccess\LoginToken\Dto;

/**
 * Antwort auf eine Code-Anfrage für die Redaktion (siehe `RequestLoginUseCase`): der Token für den
 * anfragenden Browser — auch dann, wenn die E-Mail-Adresse zu keinem Benutzer gehört, damit die
 * Antwort nichts darüber verrät.
 */
readonly class LoginRequestResponse
{
    public function __construct(
        public string $accessToken,
        public int $validMinutes,
    ) {
    }
}
