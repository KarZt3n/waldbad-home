<?php

namespace App\Tests\Unit\Logic\IdentityAccess\LoginToken\UseCase;

use App\Logic\Common\AccessCodeGeneratorInterface;
use App\Logic\Common\AccessCodeHasher;
use App\Logic\Common\ClockInterface;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\IdentityAccess\LoginToken\Manager\LoginTokenManagerInterface;
use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;
use App\Logic\IdentityAccess\LoginToken\UseCase\IssueLoginCodeUseCase;
use App\Logic\IdentityAccess\User\Manager\UserManagerInterface;
use App\Logic\IdentityAccess\User\Model\CmsModule;
use App\Logic\IdentityAccess\User\Model\ModuleAccess;
use App\Logic\IdentityAccess\User\Model\ModuleRole;
use App\Logic\IdentityAccess\User\Model\User;
use App\Logic\Settings\Email\Manager\EmailSettingsManagerInterface;
use App\Logic\Settings\Email\Model\EmailSettings;
use App\Logic\Settings\Email\Service\NotificationMailer;
use App\Logic\Settings\MailSignature\Manager\MailSignatureManagerInterface;
use App\Logic\Settings\MailTemplate\Manager\MailTemplateManagerInterface;
use App\Logic\Settings\MailTemplate\Model\MailTemplate;
use App\Logic\Settings\MailTemplate\Model\MailTemplateKey;
use App\Logic\Settings\MailTemplate\Service\BrandedEmailLayout;
use App\Logic\Settings\MailTemplate\Service\EmailLogoProviderInterface;
use App\Logic\Settings\MailTemplate\Service\MailContentRenderer;
use App\Logic\Settings\MailTemplate\Service\MailTemplateRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class IssueLoginCodeUseCaseTest extends TestCase
{
    private const string TOKEN_HASH = 'browser-token-hash';

    public function testDoesNothingForAnInvalidEmailFormat(): void
    {
        $users = $this->createMock(UserManagerInterface::class);
        $users->expects(self::never())->method('findByEmail');

        $this->useCase($users, $this->createStub(LoginTokenManagerInterface::class))->execute('not-an-email', self::TOKEN_HASH);
    }

    public function testDoesNothingWhenNoUserUsesThatEmail(): void
    {
        $users = $this->createStub(UserManagerInterface::class);
        $users->method('findByEmail')->willReturn(null);
        $tokens = $this->createMock(LoginTokenManagerInterface::class);
        $tokens->expects(self::never())->method('save');
        $tokens->expects(self::never())->method('consumeOpenForEmail');

        $this->useCase($users, $tokens)->execute('unknown@example.test', self::TOKEN_HASH);
    }

    /**
     * Ein gesperrter Benutzer erhält keinen Code — dieselbe Antwort wie bei einer unbekannten
     * E-Mail-Adresse liefert der aufrufende Controller ohnehin immer (siehe `RequestLoginUseCase`).
     */
    public function testDoesNothingWhenTheUserIsSuspended(): void
    {
        $users = $this->createStub(UserManagerInterface::class);
        $users->method('findByEmail')->willReturn($this->user(active: false));
        $tokens = $this->createMock(LoginTokenManagerInterface::class);
        $tokens->expects(self::never())->method('save');

        $this->useCase($users, $tokens)->execute('erika@example.test', self::TOKEN_HASH);
    }

    public function testConsumesOpenLoginsSavesTheBrowserTokenWithHashedCodeAndMailsTheCode(): void
    {
        $users = $this->createStub(UserManagerInterface::class);
        $users->method('findByEmail')->willReturn($this->user());

        $now = new \DateTimeImmutable('2026-06-01T10:00:00+02:00');
        $calls = [];
        $savedToken = null;
        $tokens = $this->createMock(LoginTokenManagerInterface::class);
        $tokens->expects(self::once())->method('consumeOpenForEmail')->with('erika@example.test', $now)
            ->willReturnCallback(function () use (&$calls): void {
                $calls[] = 'consumeOpen';
            });
        $tokens->expects(self::once())->method('save')->willReturnCallback(
            function (LoginToken $token) use (&$savedToken, &$calls): LoginToken {
                $calls[] = 'save';
                $savedToken = $token;

                return $token;
            },
        );

        $capturedEmail = null;
        $this->useCase($users, $tokens, $now, $this->configuredMailer($capturedEmail))->execute('  Erika@Example.test  ', self::TOKEN_HASH);

        self::assertSame(['consumeOpen', 'save'], $calls);
        self::assertNotNull($savedToken);
        self::assertSame('erika@example.test', $savedToken->email);
        self::assertSame(self::TOKEN_HASH, $savedToken->tokenHash);
        self::assertEquals($now->modify('+10 minutes'), $savedToken->expiresAt);
        self::assertTrue((new AccessCodeHasher())->verify('482913', $savedToken->codeHash));
        self::assertSame(0, $savedToken->failedAttempts);
        self::assertFalse($savedToken->isConsumed());

        self::assertNotNull($capturedEmail);
        self::assertStringContainsString('482913', (string) $capturedEmail->getSubject());
        self::assertStringContainsString('482913', (string) $capturedEmail->getTextBody());
        self::assertStringContainsString('10 Minuten', (string) $capturedEmail->getTextBody());
        self::assertStringNotContainsString('http', (string) $capturedEmail->getTextBody());
    }

    public function testLogsInsteadOfThrowingWhenSomethingFails(): void
    {
        $users = $this->createStub(UserManagerInterface::class);
        $users->method('findByEmail')->willThrowException(new \RuntimeException('DB down'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');

        $this->useCase($users, $this->createStub(LoginTokenManagerInterface::class), logger: $logger)->execute('erika@example.test', self::TOKEN_HASH);
    }

    private function useCase(
        UserManagerInterface $users,
        LoginTokenManagerInterface $tokens,
        ?\DateTimeImmutable $now = null,
        ?NotificationMailer $mailer = null,
        ?LoggerInterface $logger = null,
    ): IssueLoginCodeUseCase {
        $clock = $this->createStub(ClockInterface::class);
        $clock->method('now')->willReturn($now ?? new \DateTimeImmutable('2026-06-01T10:00:00+02:00'));
        $codeGenerator = $this->createStub(AccessCodeGeneratorInterface::class);
        $codeGenerator->method('generate')->willReturn('482913');

        return new IssueLoginCodeUseCase(
            $users,
            $tokens,
            $codeGenerator,
            new AccessCodeHasher(),
            $this->identifierGenerator('token-id-1'),
            $clock,
            $mailer ?? $this->noopMailer(),
            $logger ?? $this->createStub(LoggerInterface::class),
        );
    }

    private function user(bool $active = true): User
    {
        return new User(
            id: 'user-1',
            email: 'erika@example.test',
            displayName: 'Erika Musterfrau',
            roles: [],
            moduleAccess: [new ModuleAccess(CmsModule::Pages, ModuleRole::Viewer)],
            active: $active,
            version: 1,
            createdAt: new \DateTimeImmutable('2026-01-01'),
            updatedAt: new \DateTimeImmutable('2026-01-01'),
            lastLoginAt: null,
        );
    }

    private function identifierGenerator(string $id): IdentifierGeneratorInterface
    {
        $generator = $this->createStub(IdentifierGeneratorInterface::class);
        $generator->method('generate')->willReturn($id);

        return $generator;
    }

    private function noopMailer(): NotificationMailer
    {
        $emailSettingsManager = $this->createStub(EmailSettingsManagerInterface::class);
        $emailSettingsManager->method('get')->willReturn(new EmailSettings([]));

        return new NotificationMailer(
            $this->createStub(MailerInterface::class),
            $emailSettingsManager,
            $this->realRenderer(),
            new BrandedEmailLayout(),
            $this->createStub(EmailLogoProviderInterface::class),
            $this->createStub(LoggerInterface::class),
            'from@example.test',
            'Verein',
        );
    }

    private function configuredMailer(?Email &$capturedEmail): NotificationMailer
    {
        $emailSettingsManager = $this->createStub(EmailSettingsManagerInterface::class);
        $emailSettingsManager->method('get')->willReturn(new EmailSettings([]));

        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $email) use (&$capturedEmail): void {
            $capturedEmail = $email;
        });

        return new NotificationMailer(
            $mailer,
            $emailSettingsManager,
            $this->realRenderer(),
            new BrandedEmailLayout(),
            $this->createStub(EmailLogoProviderInterface::class),
            $this->createStub(LoggerInterface::class),
            'from@example.test',
            'Verein',
        );
    }

    private function realRenderer(): MailTemplateRenderer
    {
        $manager = $this->createStub(MailTemplateManagerInterface::class);
        $manager->method('resolve')->willReturnCallback(
            static fn (MailTemplateKey $key): MailTemplate => new MailTemplate($key, $key->defaultSubject(), $key->defaultBody()),
        );

        return new MailTemplateRenderer($manager, new MailContentRenderer(), $this->createStub(MailSignatureManagerInterface::class));
    }
}
