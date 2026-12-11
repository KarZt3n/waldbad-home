<?php

namespace App\Tests\Unit\Logic\IdentityAccess\LoginToken\UseCase;

use App\Logic\Common\Messaging\AsyncEventPublisherInterface;
use App\Logic\Common\SecureTokenGeneratorInterface;
use App\Logic\IdentityAccess\LoginToken\Event\LoginRequestedEvent;
use App\Logic\IdentityAccess\LoginToken\UseCase\RequestLoginUseCase;
use PHPUnit\Framework\TestCase;

final class RequestLoginUseCaseTest extends TestCase
{
    /**
     * Der Browser erhält den Token selbst, die asynchrone Verarbeitung nur dessen Hash — für jede
     * Adresse gleich, ob es dazu einen Benutzer gibt, entscheidet erst `IssueLoginCodeUseCase`.
     */
    public function testReturnsTheTokenAndPublishesOnlyItsHash(): void
    {
        $tokenGenerator = $this->createStub(SecureTokenGeneratorInterface::class);
        $tokenGenerator->method('generate')->willReturn('raw-token-value');

        $published = null;
        $publisher = $this->createMock(AsyncEventPublisherInterface::class);
        $publisher->expects(self::once())->method('publish')->willReturnCallback(
            function (object $event) use (&$published): void {
                $published = $event;
            },
        );

        $response = (new RequestLoginUseCase($tokenGenerator, $publisher))->execute('erika@example.test');

        self::assertSame('raw-token-value', $response->accessToken);
        self::assertSame(10, $response->validMinutes);
        self::assertInstanceOf(LoginRequestedEvent::class, $published);
        self::assertSame('erika@example.test', $published->email);
        self::assertSame(hash('sha256', 'raw-token-value'), $published->tokenHash);
    }
}
