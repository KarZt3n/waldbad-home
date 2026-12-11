<?php

namespace App\Logic\IdentityAccess\LoginToken\UseCase;

use App\Logic\Common\Messaging\AsyncEventPublisherInterface;
use App\Logic\Common\SecureTokenGeneratorInterface;
use App\Logic\IdentityAccess\LoginToken\Dto\LoginRequestResponse;
use App\Logic\IdentityAccess\LoginToken\Event\LoginRequestedEvent;
use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;

/**
 * Fordert einen Anmeldecode für das Redaktions-Backend an (siehe `LoginToken`): Der Token geht sofort
 * an den anfragenden Browser, immer — unabhängig davon, ob die Adresse zu einem aktiven Benutzer
 * gehört. Ob es den Benutzer gibt, prüft erst `IssueLoginCodeUseCase` asynchron, damit weder Antwort
 * noch Antwortzeit etwas darüber verraten.
 */
readonly class RequestLoginUseCase
{
    public function __construct(
        private SecureTokenGeneratorInterface $tokenGenerator,
        private AsyncEventPublisherInterface $eventPublisher,
    ) {
    }

    public function execute(string $email): LoginRequestResponse
    {
        $rawToken = $this->tokenGenerator->generate();
        $this->eventPublisher->publish(new LoginRequestedEvent($email, hash('sha256', $rawToken)));

        return new LoginRequestResponse($rawToken, LoginToken::VALIDITY_MINUTES);
    }
}
