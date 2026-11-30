<?php

namespace App\Data\Content\Footer\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Eine Zeile je Seitenmenü (siehe `FooterNavigation`); die Id ist der Wert von `PageLinkMenu`
 * (`default` = Footer), sodass je Menü höchstens eine Zeile entsteht.
 */
#[ORM\Entity]
#[ORM\Table(name: 'footer_navigation_settings')]
class FooterNavigationEntity
{

    /**
     * @param list<string> $pageIds
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 20)]
        private string $id,
        #[ORM\Column(type: Types::JSON)]
        private array $pageIds,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $updatedAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @return list<string>
     */
    public function getPageIds(): array
    {
        return $this->pageIds;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @param list<string> $pageIds
     */
    public function update(array $pageIds, \DateTimeImmutable $updatedAt): void
    {
        $this->pageIds = $pageIds;
        $this->updatedAt = $updatedAt;
    }
}
