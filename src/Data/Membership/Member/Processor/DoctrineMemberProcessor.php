<?php

namespace App\Data\Membership\Member\Processor;

use App\Data\Membership\Member\Entity\MemberEntity;
use App\Data\Membership\Member\History\Mapper\MemberChangeMapper;
use App\Data\Membership\Member\Mapper\MemberMapper;
use App\Logic\Common\ClockInterface;
use App\Logic\Common\Exception\BusinessRuleViolationException;
use App\Logic\Common\Exception\ConcurrencyException;
use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\MemberProcessorInterface;
use App\Logic\Membership\Member\Model\Member;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;

readonly class DoctrineMemberProcessor implements MemberProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MemberMapper $mapper,
        private ClockInterface $clock,
        private MemberChangeMapper $changeMapper,
    ) {
    }

    public function save(Member $member, ?MemberChange $change = null): Member
    {
        $entity = $this->stage($member);
        $this->stageChanges($change === null ? [] : [$change]);
        $this->flush(sprintf('Die Mitgliedsnummer "%s" ist bereits vergeben.', $member->memberNumber));

        return $this->mapper->toModel($entity);
    }

    public function saveAll(array $members, array $changes = []): void
    {
        if ($members === []) {
            return;
        }
        // Ein einziger flush: Jeder flush prüft alle verwalteten Entities auf Änderungen, ein flush
        // pro Mitglied wird bei vielen geladenen Mitgliedern quadratisch langsam.
        foreach ($members as $member) {
            $this->stage($member);
        }
        $this->stageChanges($changes);
        $this->flush('Eine der Mitgliedsnummern ist bereits vergeben.');
    }

    /**
     * Soft-Delete: markiert den Datensatz nur als gelöscht. Bemerkungen, Einmalgebühren und die
     * Mitgliedsnummer bleiben erhalten; die Nummer wird nicht erneut vergeben.
     */
    public function delete(string $id, ?MemberChange $change = null): void
    {
        $entity = $this->entityManager->find(MemberEntity::class, $id);
        if ($entity === null || $entity->isDeleted()) {
            throw new MemberNotFoundException($id);
        }
        $entity->markDeleted($this->clock->now());
        $this->stageChanges($change === null ? [] : [$change]);
        $this->entityManager->flush();
    }

    public function deleteAll(array $ids, array $changes = []): void
    {
        $now = $this->clock->now();
        // Erst alle prüfen, dann markieren und einmal flushen: Fehlt eines, bleibt nichts halb gelöscht.
        $entities = [];
        foreach ($ids as $id) {
            $entity = $this->entityManager->find(MemberEntity::class, $id);
            if ($entity === null || $entity->isDeleted()) {
                throw new MemberNotFoundException($id);
            }
            $entities[] = $entity;
        }
        foreach ($entities as $entity) {
            $entity->markDeleted($now);
        }
        $this->stageChanges($changes);
        $this->entityManager->flush();
    }

    public function restoreAll(array $snapshots, array $changes = []): void
    {
        if ($snapshots === []) {
            return;
        }
        $this->entityManager->wrapInTransaction(function () use ($snapshots, $changes): void {
            foreach ($snapshots as $snapshot) {
                $existing = $this->entityManager->find(MemberEntity::class, $snapshot->member->id);
                $entity = $this->mapper->restoreEntity($snapshot, $existing);
                if ($existing === null) {
                    $this->entityManager->persist($entity);
                }
            }
            $this->stageChanges($changes);
            $this->flush('Eine der Mitgliedsnummern ist bereits vergeben.');
        });
    }

    private function stage(Member $member): MemberEntity
    {
        if ($member->version === 0) {
            $entity = $this->mapper->createEntity($member, $this->clock->now());
            $this->entityManager->persist($entity);

            return $entity;
        }

        $entity = $this->entityManager->find(MemberEntity::class, $member->id);
        if ($entity === null || $entity->isDeleted()) {
            throw new MemberNotFoundException($member->id);
        }
        try {
            $this->entityManager->lock($entity, LockMode::OPTIMISTIC, $member->version);
        } catch (OptimisticLockException $exception) {
            throw $this->concurrencyException($exception);
        }
        $this->mapper->updateEntity($member, $entity, $this->clock->now());

        return $entity;
    }

    /**
     * @param list<MemberChange> $changes
     */
    private function stageChanges(array $changes): void
    {
        foreach ($changes as $change) {
            $this->entityManager->persist($this->changeMapper->createEntity($change));
        }
    }

    private function flush(string $duplicateMemberNumberMessage): void
    {
        try {
            $this->entityManager->flush();
        } catch (OptimisticLockException $exception) {
            throw $this->concurrencyException($exception);
        } catch (UniqueConstraintViolationException $exception) {
            throw new BusinessRuleViolationException($duplicateMemberNumberMessage, previous: $exception);
        }
    }

    private function concurrencyException(OptimisticLockException $exception): ConcurrencyException
    {
        return new ConcurrencyException(
            'Das Mitglied wurde zwischenzeitlich geändert. Bitte lade die Daten neu.',
            previous: $exception,
        );
    }
}
