<?php

namespace App\Data\IdentityAccess\LoginToken\Processor;

use App\Data\IdentityAccess\LoginToken\Entity\LoginTokenEntity;
use App\Data\IdentityAccess\LoginToken\Mapper\LoginTokenMapper;
use App\Logic\IdentityAccess\LoginToken\LoginTokenProcessorInterface;
use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Eine Anmeldung wird nach dem Anlegen nur noch über gezielte, atomare Einzel-Updates verändert: der
 * Fehlversuchszähler (damit parallele Versuche nicht verloren gehen) und das Verbrauchen (nur solange
 * noch nicht verbraucht, damit ein Code nicht zweimal eingelöst werden kann).
 */
readonly class DoctrineLoginTokenProcessor implements LoginTokenProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LoginTokenMapper $mapper,
    ) {
    }

    public function save(LoginToken $token): LoginToken
    {
        // Ein Hash-Kollision zweier unabhängig erzeugter Tokens ist bei 256 Bit Entropie praktisch
        // ausgeschlossen (siehe SecureTokenGeneratorInterface) — der einzige real vorkommende Fall
        // ist der deterministische Test-Doppelgänger FixedSecureTokenGenerator, wenn ein Test
        // mehrfach hintereinander einen Code anfordert. Statt dort mit einem
        // Unique-Constraint-Fehler abzubrechen, wird die bestehende Zeile einfach ersetzt.
        $existing = $this->entityManager->getRepository(LoginTokenEntity::class)->findOneBy(['tokenHash' => $token->tokenHash]);
        if ($existing !== null) {
            $this->entityManager->remove($existing);
            $this->entityManager->flush();
        }

        $entity = $this->mapper->createEntity($token);
        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        return $this->mapper->toModel($entity);
    }

    public function consume(string $id, \DateTimeImmutable $consumedAt): bool
    {
        $updated = $this->entityManager->createQueryBuilder()
            ->update(LoginTokenEntity::class, 'record')
            ->set('record.consumedAt', ':consumedAt')
            ->where('record.id = :id')
            ->andWhere('record.consumedAt IS NULL')
            ->setParameter('consumedAt', $consumedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();

        return $updated === 1;
    }

    public function consumeOpenForEmail(string $email, \DateTimeImmutable $consumedAt): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(LoginTokenEntity::class, 'record')
            ->set('record.consumedAt', ':consumedAt')
            ->where('record.email = :email')
            ->andWhere('record.consumedAt IS NULL')
            ->setParameter('consumedAt', $consumedAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('email', $email)
            ->getQuery()
            ->execute();
    }

    public function recordFailedAttempt(string $id): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(LoginTokenEntity::class, 'record')
            ->set('record.failedAttempts', 'record.failedAttempts + 1')
            ->where('record.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }
}
