<?php

namespace App\Tests\Integration\Data\Common;

use App\Data\Common\RandomAccessCodeGenerator;
use PHPUnit\Framework\TestCase;

final class RandomAccessCodeGeneratorTest extends TestCase
{
    public function testGeneratesSixDigits(): void
    {
        $generator = new RandomAccessCodeGenerator();

        for ($run = 0; $run < 200; ++$run) {
            self::assertMatchesRegularExpression('/^\d{6}$/', $generator->generate());
        }
    }
}
