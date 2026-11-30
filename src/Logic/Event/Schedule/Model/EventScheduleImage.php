<?php

namespace App\Logic\Event\Schedule\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;

/** Weiteres Bild einer Veranstaltung, das unter dem Hauptbild als Galerie erscheint. */
readonly class EventScheduleImage
{
    public string $url;
    public ?string $alt;

    public function __construct(
        public string $id,
        public int $position,
        string $url,
        ?string $alt,
    ) {
        $this->url = trim($url);
        $this->alt = $alt === null || trim($alt) === '' ? null : trim($alt);

        if ($this->url === '') {
            throw new BusinessRuleViolationException('Ein weiteres Bild benötigt eine Bild-URL.');
        }
        if (mb_strlen($this->url) > 255) {
            throw new BusinessRuleViolationException('Die URL eines weiteren Bildes darf höchstens 255 Zeichen lang sein.');
        }
        if ($this->alt !== null && mb_strlen($this->alt) > 255) {
            throw new BusinessRuleViolationException('Der Alternativtext eines weiteren Bildes darf höchstens 255 Zeichen lang sein.');
        }
    }

    public function withPosition(int $position): self
    {
        return new self(id: $this->id, position: $position, url: $this->url, alt: $this->alt);
    }

    public function withUrl(string $url): self
    {
        return new self(id: $this->id, position: $this->position, url: $url, alt: $this->alt);
    }
}
