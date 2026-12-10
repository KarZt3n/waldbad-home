<?php

namespace App\Tests\Unit\Logic\Membership\MemberAccess\UseCase;

use App\Logic\Membership\MemberAccess\Manager\MemberAccessTokenManagerInterface;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;
use App\Logic\Membership\MemberAccess\UseCase\EndMemberAccessSessionUseCase;
use PHPUnit\Framework\TestCase;

final class EndMemberAccessSessionUseCaseTest extends TestCase
{
    public function testDeletesTheAccessOfTheSession(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findBySessionHash')->willReturnCallback(static function (string $hash): MemberAccessToken {
            self::assertSame(hash('sha256', 'raw-session'), $hash);

            return new MemberAccessToken('token-1', 'erika@example.test', hash('sha256', 'raw-token'), new \DateTimeImmutable('+1 hour'), 'Bad-001', 'code-hash', sessionHash: $hash);
        });
        $tokens->expects(self::once())->method('delete')->with('token-1');

        (new EndMemberAccessSessionUseCase($tokens))->execute('raw-session');
    }

    public function testIgnoresAnUnknownSession(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findBySessionHash')->willReturn(null);
        $tokens->expects(self::never())->method('delete');

        (new EndMemberAccessSessionUseCase($tokens))->execute('raw-session');
    }
}
