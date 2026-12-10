<?php

namespace App\Tests\Support;

use App\Logic\Common\AccessCodeGeneratorInterface;

/**
 * Ersetzt im Testumfeld den echten, zufälligen Code-Generator (siehe config/services_test.yaml) mit
 * einem festen Wert — analog zu `FixedSecureTokenGenerator`, damit Funktionstests den Code aus der
 * Zugangsmail (siehe `MemberAccessToken`) vorhersagen können.
 */
readonly class FixedAccessCodeGenerator implements AccessCodeGeneratorInterface
{
    public const string CODE = '482913';

    public function generate(): string
    {
        return self::CODE;
    }
}
