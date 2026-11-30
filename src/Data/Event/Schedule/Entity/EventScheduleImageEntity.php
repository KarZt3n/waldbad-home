<?php

namespace App\Data\Event\Schedule\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'event_schedule_image')]
#[ORM\Index(name: 'idx_event_schedule_image_schedule_position', columns: ['schedule_id', 'position'])]
class EventScheduleImageEntity
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 36)]
        private string $id,
        #[ORM\ManyToOne(targetEntity: EventScheduleEntity::class, inversedBy: 'images')]
        #[ORM\JoinColumn(name: 'schedule_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private EventScheduleEntity $schedule,
        #[ORM\Column(type: Types::INTEGER)]
        private int $position,
        #[ORM\Column(type: Types::STRING, length: 255)]
        private string $url,
        #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
        private ?string $alt,
    ) {
    }

    public function getId(): string { return $this->id; }
    public function getPosition(): int { return $this->position; }
    public function getUrl(): string { return $this->url; }
    public function getAlt(): ?string { return $this->alt; }

    public function update(int $position, string $url, ?string $alt): void
    {
        $this->position = $position;
        $this->url = $url;
        $this->alt = $alt;
    }
}
