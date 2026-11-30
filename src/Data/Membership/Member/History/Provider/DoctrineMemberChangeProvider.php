<?php

namespace App\Data\Membership\Member\History\Provider;

use App\Data\Membership\Member\History\Entity\MemberChangeEntity;
use App\Data\Membership\Member\History\Mapper\MemberChangeMapper;
use App\Logic\Membership\Member\History\MemberChangeProviderInterface;
use Doctrine\ORM\EntityManagerInterface;

readonly class DoctrineMemberChangeProvider implements MemberChangeProviderInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MemberChangeMapper $mapper,
    ) {
    }

    public function findByMemberId(string $memberId): array
    {
        $entities = $this->entityManager->getRepository(MemberChangeEntity::class)
            ->findBy(['memberId' => $memberId], ['occurredAtMicros' => 'DESC']);

        return array_map($this->mapper->toModel(...), $entities);
    }
}
