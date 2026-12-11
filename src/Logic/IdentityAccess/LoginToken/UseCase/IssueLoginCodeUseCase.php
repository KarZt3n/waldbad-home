<?php

namespace App\Logic\IdentityAccess\LoginToken\UseCase;

use App\Logic\Common\AccessCodeGeneratorInterface;
use App\Logic\Common\AccessCodeHasher;
use App\Logic\Common\ClockInterface;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\IdentityAccess\LoginToken\Manager\LoginTokenManagerInterface;
use App\Logic\IdentityAccess\LoginToken\Model\LoginToken;
use App\Logic\IdentityAccess\User\Manager\UserManagerInterface;
use App\Logic\Settings\Email\Model\AssociationName;
use App\Logic\Settings\Email\Service\NotificationMailer;
use App\Logic\Settings\MailTemplate\Model\MailTemplateKey;
use Psr\Log\LoggerInterface;

/**
 * Zweiter, asynchroner Teil von `RequestLoginUseCase`: Gehört die Adresse zu einem aktiven Benutzer,
 * wird die Anmeldung zum Token des Browsers angelegt und der Code per Mail verschickt. Noch offene
 * ältere Anmeldungen derselben Adresse werden dabei verbraucht, damit ein Angreifer durch wiederholtes
 * Anfordern nicht mehrere Codes gleichzeitig durchprobieren kann. Bewusst „best effort“: Fehler
 * werden nur protokolliert.
 */
readonly class IssueLoginCodeUseCase
{
    public function __construct(
        private UserManagerInterface $users,
        private LoginTokenManagerInterface $tokens,
        private AccessCodeGeneratorInterface $codeGenerator,
        private AccessCodeHasher $codeHasher,
        private IdentifierGeneratorInterface $identifierGenerator,
        private ClockInterface $clock,
        private NotificationMailer $notificationMailer,
        private LoggerInterface $logger,
    ) {
    }

    public function execute(string $email, string $tokenHash): void
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }

        try {
            $user = $this->users->findByEmail($email);
            if ($user === null || !$user->active) {
                return;
            }

            $now = $this->clock->now();
            $code = $this->codeGenerator->generate();
            $this->tokens->consumeOpenForEmail($email, $now);
            $this->tokens->save(new LoginToken(
                id: $this->identifierGenerator->generate(),
                email: $email,
                tokenHash: $tokenHash,
                expiresAt: $now->modify('+'.LoginToken::VALIDITY_MINUTES.' minutes'),
                codeHash: $this->codeHasher->hash($code),
            ));

            $this->notificationMailer->sendTo($email, MailTemplateKey::AdminLoginCode, [
                'code' => $code,
                'gueltig_minuten' => (string) LoginToken::VALIDITY_MINUTES,
                'vereinsname' => AssociationName::CURRENT,
            ]);
        } catch (\Throwable $exception) {
            $this->logger->error('Anmeldecode für die Redaktion konnte nicht erstellt/versendet werden: {message}', [
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
