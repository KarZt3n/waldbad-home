<?php

namespace App\UI\Membership\Member\History;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Merkt sich den laufenden Konsolenbefehl — im Unterschied zu einer HTTP-Anfrage steht er sonst
 * nirgends im Container bereit (siehe `RoutingMemberChangeOriginResolver`).
 */
final class ConsoleCommandTracker implements EventSubscriberInterface
{
    private ?string $commandName = null;

    public static function getSubscribedEvents(): array
    {
        return [ConsoleEvents::COMMAND => 'onCommand'];
    }

    public function onCommand(ConsoleCommandEvent $event): void
    {
        $this->commandName = $event->getCommand()?->getName();
    }

    public function commandName(): ?string
    {
        return $this->commandName;
    }
}
