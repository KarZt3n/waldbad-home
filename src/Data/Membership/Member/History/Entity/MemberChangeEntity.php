<?php

namespace App\Data\Membership\Member\History\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Bewusst ohne Fremdschlüssel auf `member`: Die Historie bleibt unabhängig vom Mitgliedsdatensatz
 * erhalten.
 */
#[ORM\Entity]
#[ORM\Table(name: 'member_change')]
#[ORM\Index(name: 'idx_member_change_member_micros', columns: ['member_id', 'occurred_at_micros'])]
class MemberChangeEntity
{
    /**
     * @param list<array{field: string, old: ?string, new: ?string}> $fieldChanges
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 36)]
        private string $id,
        #[ORM\Column(type: Types::STRING, length: 36)]
        private string $memberId,
        #[ORM\Column(type: Types::STRING, length: 20)]
        private string $kind,
        #[ORM\Column(type: Types::STRING, length: 40, nullable: true)]
        private ?string $action,
        #[ORM\Column(type: Types::STRING, length: 20)]
        private string $actorType,
        #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
        private ?string $actorDisplayName,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $occurredAt,
        /**
         * Zeitpunkt in Mikrosekunden seit 1970, nur zum Sortieren: `occurred_at` ist in MySQL nur
         * sekundengenau, mehrere Änderungen eines Requests stünden sonst in zufälliger Reihenfolge.
         */
        #[ORM\Column(type: Types::BIGINT)]
        private int $occurredAtMicros,
        #[ORM\Column(type: Types::JSON)]
        private array $fieldChanges,
    ) {
    }

    public function getId(): string { return $this->id; }
    public function getMemberId(): string { return $this->memberId; }
    public function getKind(): string { return $this->kind; }
    public function getAction(): ?string { return $this->action; }
    public function getActorType(): string { return $this->actorType; }
    public function getActorDisplayName(): ?string { return $this->actorDisplayName; }
    public function getOccurredAt(): \DateTimeImmutable { return $this->occurredAt; }

    /**
     * Roh aus der JSON-Spalte — die Form prüft der Mapper.
     *
     * @return array<mixed>
     */
    public function getFieldChanges(): array { return $this->fieldChanges; }
}
