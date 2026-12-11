<?php

namespace App\Tests\Integration\Data\Membership\MemberAccess\Processor;

use App\Data\Membership\MemberAccess\Processor\DoctrineMemberAccessTokenProcessor;
use App\Data\Membership\MemberAccess\Provider\DoctrineMemberAccessTokenProvider;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineMemberAccessTokenProcessorTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private DoctrineMemberAccessTokenProcessor $processor;
    private DoctrineMemberAccessTokenProvider $provider;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $processor = self::getContainer()->get(DoctrineMemberAccessTokenProcessor::class);
        $provider = self::getContainer()->get(DoctrineMemberAccessTokenProvider::class);
        if (!$entityManager instanceof EntityManagerInterface || !$processor instanceof DoctrineMemberAccessTokenProcessor || !$provider instanceof DoctrineMemberAccessTokenProvider) {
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

    /** Offene Anfragen derselben Adresse verschwinden, laufende Sitzungen und andere Adressen bleiben. */
    public function testDeletePendingForEmailKeepsSessionsAndOtherAddresses(): void
    {
        $this->processor->save($this->token('11111111-1111-4111-8111-111111111111', 'hash-1'));
        $this->processor->save($this->token('22222222-2222-4222-8222-222222222222', 'hash-2'));
        $this->processor->authenticate('22222222-2222-4222-8222-222222222222', 'session-hash', new \DateTimeImmutable('2026-06-01T11:00:00'));
        $this->processor->save($this->token('33333333-3333-4333-8333-333333333333', 'hash-3', 'andere@example.test'));

        $this->processor->deletePendingForEmail('erika@example.test');
        $this->entityManager->clear();

        self::assertNull($this->provider->findByHash('hash-1'));
        self::assertNotNull($this->provider->findBySessionHash('session-hash'));
        self::assertNotNull($this->provider->findByHash('hash-3'));
    }

    private function token(string $id, string $tokenHash, string $email = 'erika@example.test'): MemberAccessToken
    {
        return new MemberAccessToken(
            id: $id,
            email: $email,
            tokenHash: $tokenHash,
            expiresAt: new \DateTimeImmutable('2026-06-01T10:10:00'),
            primaryMemberNumber: 'Bad-001',
            codeHash: 'code-hash',
        );
    }
}
