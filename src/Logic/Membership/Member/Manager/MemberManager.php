<?php

namespace App\Logic\Membership\Member\Manager;

use App\Logic\Membership\Member\Exception\MemberNotFoundException;
use App\Logic\Membership\Member\History\Mapping\MemberChangeFactory;
use App\Logic\Membership\Member\History\Model\MemberChange;
use App\Logic\Membership\Member\MemberProcessorInterface;
use App\Logic\Membership\Member\MemberProviderInterface;
use App\Logic\Membership\Member\Model\Member;

readonly class MemberManager implements MemberManagerInterface
{
    public function __construct(
        private MemberProviderInterface $provider,
        private MemberProcessorInterface $processor,
        private MemberChangeFactory $changes,
    ) {
    }

    public function get(string $id): Member
    {
        return $this->provider->find($id) ?? throw new MemberNotFoundException($id);
    }

    public function findByMemberNumber(string $memberNumber): ?Member
    {
        return $this->provider->findByMemberNumber($memberNumber);
    }

    public function findByEmail(string $email): array
    {
        return $this->provider->findByEmail($email);
    }

    public function findByPrimaryMemberNumber(string $primaryMemberNumber): array
    {
        return $this->provider->findByPrimaryMemberNumber($primaryMemberNumber);
    }

    public function findByPayerMemberId(string $payerMemberId): array
    {
        return $this->provider->findByPayerMemberId($payerMemberId);
    }

    public function search(?string $term): array
    {
        return $this->provider->search($term);
    }

    public function searchListEntries(?string $term): array
    {
        return $this->provider->searchListEntries($term);
    }

    public function searchByName(string $term): array
    {
        return $this->provider->searchByName($term);
    }

    public function save(Member $member): Member
    {
        return $this->processor->save($member, $this->changeFor($member));
    }

    public function saveAll(array $members): void
    {
        $changes = [];
        foreach ($members as $member) {
            $change = $this->changeFor($member);
            if ($change !== null) {
                $changes[] = $change;
            }
        }
        $this->processor->saveAll($members, $changes);
    }

    public function delete(string $id): void
    {
        $this->processor->delete($id, $this->changes->deleted($id));
    }

    public function deleteAll(array $ids): void
    {
        $this->processor->deleteAll($ids, array_map($this->changes->deleted(...), $ids));
    }

    public function findAllSnapshots(): array
    {
        return $this->provider->findAllSnapshots();
    }

    public function restoreAll(array $snapshots): void
    {
        $changes = [];
        foreach ($snapshots as $snapshot) {
            $changes[] = $this->changes->restored($this->provider->find($snapshot->member->id), $snapshot->member);
        }
        $this->processor->restoreAll($snapshots, $changes);
    }

    /**
     * Vergleicht mit dem gespeicherten Stand. Gibt es den nicht (mehr), scheitert das Speichern
     * ohnehin im Processor — dann entsteht auch kein Eintrag.
     */
    private function changeFor(Member $member): ?MemberChange
    {
        if ($member->version === 0) {
            return $this->changes->created($member);
        }
        $before = $this->provider->find($member->id);

        return $before === null ? null : $this->changes->updated($before, $member);
    }
}
