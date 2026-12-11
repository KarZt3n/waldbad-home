<?php

namespace App\Tests\Integration\Data\IdentityAccess\LoginToken\Processor;

use App\Data\IdentityAccess\LoginToken\Processor\DoctrineLoginTokenProcessor;
use App\Data\IdentityAccess\LoginToken\Provider\DoctrineLoginTokenProvider;
use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineLoginTokenProcessorTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrineLoginTokenProcessor $processor;
    private DoctrineLoginTokenProvider $provider;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $processor = self::getContainer()->get(DoctrineLoginTokenProcessor::class);
        $provider = self::getContainer()->get(DoctrineLoginTokenProvider::class);
        if (!$entityManager instanceof EntityManagerInterface || !$processor instanceof DoctrineLoginTokenProcessor || !$provider instanceof DoctrineLoginTokenProvider) {
            throw new \LogicException('Die Dienste sind im Testcontainer nicht verfügbar.');
        }
        $this->entityManager = $entityManager;
        $this->processor = $processor;
        $this->provider = $provider;
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    public function testSavesAndLoadsCodeHashAndFailedAttempts(): void
    {
        $this->processor->save($this->token('11111111-1111-4111-8111-111111111111', 'hash-1'));
        $this->processor->recordFailedAttempt('11111111-1111-4111-8111-111111111111');
        $this->processor->recordFailedAttempt('11111111-1111-4111-8111-111111111111');
        $this->entityManager->clear();

        $loaded = $this->provider->findByHash('hash-1');
        self::assertNotNull($loaded);
        self::assertSame('code-hash', $loaded->codeHash);
        self::assertSame(2, $loaded->failedAttempts);
        self::assertFalse($loaded->isConsumed());
    }

    public function testConsumeSucceedsOnlyOnce(): void
    {
        $this->processor->save($this->token('11111111-1111-4111-8111-111111111111', 'hash-1'));
        $now = new \DateTimeImmutable('2026-06-01T10:00:00');

        self::assertTrue($this->processor->consume('11111111-1111-4111-8111-111111111111', $now));
        self::assertFalse($this->processor->consume('11111111-1111-4111-8111-111111111111', $now));
        $this->entityManager->clear();
        self::assertTrue($this->provider->findByHash('hash-1')?->isConsumed());
    }

    public function testConsumeOpenForEmailLeavesOtherAddressesUntouched(): void
    {
        $this->processor->save($this->token('11111111-1111-4111-8111-111111111111', 'hash-1'));
        $this->processor->save($this->token('22222222-2222-4222-8222-222222222222', 'hash-2'));
        $this->processor->save($this->token('33333333-3333-4333-8333-333333333333', 'hash-3', 'andere@example.test'));

        $this->processor->consumeOpenForEmail('erika@example.test', new \DateTimeImmutable('2026-06-01T10:00:00'));
        $this->entityManager->clear();

        self::assertTrue($this->provider->findByHash('hash-1')?->isConsumed());
        self::assertTrue($this->provider->findByHash('hash-2')?->isConsumed());
        self::assertFalse($this->provider->findByHash('hash-3')?->isConsumed());
    }

    private function token(string $id, string $tokenHash, string $email = 'erika@example.test'): LoginToken
    {
        return new LoginToken(
            id: $id,
            email: $email,
            tokenHash: $tokenHash,
            expiresAt: new \DateTimeImmutable('2026-06-01T10:10:00'),
            codeHash: 'code-hash',
        );
    }
}
