<?php

namespace App\Logic\Media\Library\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;

readonly class MediaUpload
{
    public const int MAX_SIZE = 10_000_000;

    public function __construct(
        public string $temporaryPath,
        public string $originalName,
        public int $size,
        public ?string $source = null,
        public bool $convertToWebp = true,
    ) {
        if ($this->temporaryPath === '' || $this->originalName === '') {
            throw new BusinessRuleViolationException('Die Datei ist ungültig.');
        }
        if ($this->size < 1 || $this->size > self::MAX_SIZE) {
            throw new BusinessRuleViolationException('Die Datei darf maximal 10 MB groß sein.');
        }
        if ($this->source !== null && mb_strlen(trim($this->source)) > 300) {
            throw new BusinessRuleViolationException('Die Quelle darf höchstens 300 Zeichen lang sein.');
        }
    }

    public function withSource(?string $source): self
    {
        return new self($this->temporaryPath, $this->originalName, $this->size, $source, $this->convertToWebp);
    }
}
