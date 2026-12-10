<?php

namespace App\Tests\Unit\Logic\Membership\MemberAccess\UseCase;

use App\Logic\Common\ClockInterface;
use App\Logic\Common\SecureTokenGeneratorInterface;
use App\Logic\Membership\MemberAccess\Exception\InvalidMemberAccessCodeException;
use App\Logic\Membership\MemberAccess\Manager\MemberAccessTokenManagerInterface;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;
use App\Logic\Membership\MemberAccess\Service\MemberAccessCodeHasher;
use App\Logic\Membership\MemberAccess\UseCase\VerifyMemberAccessCodeUseCase;
use PHPUnit\Framework\TestCase;

final class VerifyMemberAccessCodeUseCaseTest extends TestCase
{
    private const string NOW = '2026-06-01T10:00:00+02:00';
    private const string CODE = '482913';

    /**
     * Mit dem richtigen Code wird der Zugang einmalig angemeldet: Gespeichert wird nur der Hash des
     * neuen Sitzungsgeheimnisses, die Sitzung gilt 60 Minuten.
     */
    public function testAuthenticatesWithTheRightCode(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturnCallback(function (string $hash): MemberAccessToken {
            self::assertSame(hash('sha256', 'raw-token'), $hash);

            return $this->token();
        });
        $tokens->expects(self::never())->method('recordFailedAttempt');
        $tokens->expects(self::once())->method('authenticate')
            ->with('token-1', hash('sha256', 'raw-session'), new \DateTimeImmutable('2026-06-01T11:00:00+02:00'))
            ->willReturn(true);

        $login = $this->useCase($tokens)->execute('raw-token', self::CODE);

        self::assertSame('raw-session', $login->rawSessionToken);
        self::assertEquals(new \DateTimeImmutable('2026-06-01T11:00:00+02:00'), $login->expiresAt);
    }

    public function testThrowsForAnUnknownToken(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn(null);
        $tokens->expects(self::never())->method('authenticate');

        $this->expectException(InvalidMemberAccessCodeException::class);

        $this->useCase($tokens)->execute('raw-token', self::CODE);
    }

    public function testThrowsForAnExpiredToken(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn($this->token(expiresAt: '2026-06-01T09:59:59+02:00'));
        $tokens->expects(self::never())->method('authenticate');

        $this->expectException(InvalidMemberAccessCodeException::class);

        $this->useCase($tokens)->execute('raw-token', self::CODE);
    }

    /** Derselbe Fehler wie bei einem unbekannten Token; der falsche Code zählt als Fehlversuch. */
    public function testThrowsAndRecordsAFailedAttemptForAWrongCode(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn($this->token());
        $tokens->expects(self::once())->method('recordFailedAttempt')->with('token-1');
        $tokens->expects(self::never())->method('authenticate');

        $this->expectException(InvalidMemberAccessCodeException::class);

        $this->useCase($tokens)->execute('raw-token', '000000');
    }

    /** Nach fünf falschen Codes hilft auch der richtige nicht mehr — es braucht einen neuen Code. */
    public function testThrowsForTheRightCodeOnceTheAccessIsLocked(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn($this->token(failedAttempts: MemberAccessToken::MAX_FAILED_ATTEMPTS));
        $tokens->expects(self::never())->method('recordFailedAttempt');
        $tokens->expects(self::never())->method('authenticate');

        $this->expectException(InvalidMemberAccessCodeException::class);

        $this->useCase($tokens)->execute('raw-token', self::CODE);
    }

    public function testAcceptsTheRightCodeAfterFewerFailedAttemptsThanTheLimit(): void
    {
        $tokens = $this->createStub(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn($this->token(failedAttempts: MemberAccessToken::MAX_FAILED_ATTEMPTS - 1));
        $tokens->method('authenticate')->willReturn(true);

        self::assertSame('raw-session', $this->useCase($tokens)->execute('raw-token', self::CODE)->rawSessionToken);
    }

    /** Token und Code lassen sich nur einmal einlösen. */
    public function testThrowsForAnAlreadyAuthenticatedAccess(): void
    {
        $tokens = $this->createMock(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn($this->token(sessionHash: hash('sha256', 'earlier-session')));
        $tokens->expects(self::never())->method('authenticate');

        $this->expectException(InvalidMemberAccessCodeException::class);

        $this->useCase($tokens)->execute('raw-token', self::CODE);
    }

    /** Zwei gleichzeitige Anmeldungen mit demselben Code: Nur die erste bekommt eine Sitzung. */
    public function testThrowsWhenAParallelLoginWasFaster(): void
    {
        $tokens = $this->createStub(MemberAccessTokenManagerInterface::class);
        $tokens->method('findByHash')->willReturn($this->token());
        $tokens->method('authenticate')->willReturn(false);

        $this->expectException(InvalidMemberAccessCodeException::class);

        $this->useCase($tokens)->execute('raw-token', self::CODE);
    }

    private function useCase(MemberAccessTokenManagerInterface $tokens): VerifyMemberAccessCodeUseCase
    {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable(self::NOW));
        $tokenGenerator = $this->createStub(SecureTokenGeneratorInterface::class);
        $tokenGenerator->method('generate')->willReturn('raw-session');

        return new VerifyMemberAccessCodeUseCase($tokens, new MemberAccessCodeHasher(), $tokenGenerator, $clock);
    }

    private function token(string $expiresAt = '2026-06-01T10:05:00+02:00', int $failedAttempts = 0, ?string $sessionHash = null): MemberAccessToken
    {
        return new MemberAccessToken(
            'token-1',
            'erika@example.test',
            hash('sha256', 'raw-token'),
            new \DateTimeImmutable($expiresAt),
            'Bad-001',
            password_hash(self::CODE, PASSWORD_DEFAULT),
            'member-1',
            $failedAttempts,
            $sessionHash,
        );
    }
}
