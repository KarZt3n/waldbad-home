<?php

namespace App\Data\Membership\MemberAccess\Processor;

use App\Data\Membership\MemberAccess\Mapper\MemberAccessTokenMapper;
use App\Logic\Membership\MemberAccess\MemberAccessTokenProcessorInterface;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;
use App\Data\Membership\MemberAccess\Entity\MemberAccessTokenEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ein Token wird nie inhaltlich verändert, nur einmalig angelegt — es gibt bewusst keinen
 * „update“-Zweig wie bei den übrigen Prozessoren. Ausnahmen sind gezielte, atomare Einzel-Updates:
 * der Fehlversuchszähler (damit parallele Versuche nicht verloren gehen), die einmalige Anmeldung
 * (nur solange noch keine Sitzung besteht, damit ein Code nicht zweimal eingelöst werden kann) und
 * nach einer Zahler-Übertragung mit neuer Hauptnummer die Bindung an die neue Hauptnummer. Gelöscht
 * werden Zugänge beim Abmelden und, solange noch nicht angemeldet, bei einer neuen Anfrage.
 */
readonly class DoctrineMemberAccessTokenProcessor implements MemberAccessTokenProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MemberAccessTokenMapper $mapper,
    ) {
    }

    public function save(MemberAccessToken $token): MemberAccessToken
    {
        $entity = $this->mapper->createEntity($token);
        $this->entityManager->persist($entity);
        $this->entityManager->flush();

        return $this->mapper->toModel($entity);
    }

    public function recordFailedAttempt(string $id): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(MemberAccessTokenEntity::class, 'record')
            ->set('record.failedAttempts', 'record.failedAttempts + 1')
            ->where('record.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }

    public function authenticate(string $id, string $sessionHash, \DateTimeImmutable $expiresAt): bool
    {
        $updated = $this->entityManager->createQueryBuilder()
            ->update(MemberAccessTokenEntity::class, 'record')
            ->set('record.sessionHash', ':sessionHash')
            ->set('record.expiresAt', ':expiresAt')
            ->where('record.id = :id')
            ->andWhere('record.sessionHash IS NULL')
            ->setParameter('sessionHash', $sessionHash)
            ->setParameter('expiresAt', $expiresAt, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();

        return $updated === 1;
    }

    public function delete(string $id): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(MemberAccessTokenEntity::class, 'record')
            ->where('record.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }

    public function deletePendingForEmail(string $email): void
    {
        $this->entityManager->createQueryBuilder()
            ->delete(MemberAccessTokenEntity::class, 'record')
            ->where('record.email = :email')
            ->andWhere('record.sessionHash IS NULL')
            ->setParameter('email', $email)
            ->getQuery()
            ->execute();
    }

    public function reassignHousehold(string $fromPrimaryMemberNumber, string $toPrimaryMemberNumber): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(MemberAccessTokenEntity::class, 'record')
            ->set('record.primaryMemberNumber', ':to')
            ->where('record.primaryMemberNumber = :from')
            ->setParameter('to', $toPrimaryMemberNumber)
            ->setParameter('from', $fromPrimaryMemberNumber)
            ->getQuery()
            ->execute();
    }
}
