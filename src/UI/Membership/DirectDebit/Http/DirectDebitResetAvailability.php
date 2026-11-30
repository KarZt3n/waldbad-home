<?php

namespace App\UI\Membership\DirectDebit\Http;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Das Zurücksetzen der Lastschrift-Exporte gibt es nur auf dem ddev-Entwicklungssystem: ddev setzt
 * `IS_DDEV_PROJECT` im Container; zusätzlich nie in der prod-Umgebung.
 */
readonly class DirectDebitResetAvailability
{
    public function __construct(
        #[Autowire(env: 'bool:default::IS_DDEV_PROJECT')]
        private bool $ddev,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->ddev && $this->environment !== 'prod';
    }
}
