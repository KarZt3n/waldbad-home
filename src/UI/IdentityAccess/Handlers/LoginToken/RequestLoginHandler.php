<?php

namespace App\UI\IdentityAccess\Handlers\LoginToken;

use App\Logic\IdentityAccess\LoginToken\Event\LoginRequestedEvent;
use App\Logic\IdentityAccess\LoginToken\UseCase\IssueLoginCodeUseCase;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
readonly class RequestLoginHandler
{
    public function __construct(private IssueLoginCodeUseCase $useCase)
    {
    }

    public function __invoke(LoginRequestedEvent $event): void
    {
        $this->useCase->execute($event->email, $event->tokenHash);
    }
}
