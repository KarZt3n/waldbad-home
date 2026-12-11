<?php

namespace App\Logic\Membership\MemberAccess\UseCase;

use App\Logic\Common\AccessCodeGeneratorInterface;
use App\Logic\Common\ClockInterface;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\Common\SecureTokenGeneratorInterface;
use App\Logic\Membership\Member\Manager\MemberManagerInterface;
use App\Logic\Membership\Member\Model\Member;
use App\Logic\Membership\MemberAccess\Dto\MemberAccessRequestResponse;
use App\Logic\Membership\MemberAccess\Manager\MemberAccessTokenManagerInterface;
use App\Logic\Membership\MemberAccess\Model\MemberAccessToken;
use App\Logic\Common\AccessCodeHasher;
use App\Logic\Membership\MemberAccess\Service\MemberPayerGroupResolver;
use App\Logic\Settings\Email\Model\AssociationName;
use App\Logic\Settings\Email\Service\NotificationMailer;
use App\Logic\Settings\MailTemplate\Model\MailTemplateKey;
use Psr\Log\LoggerInterface;

/**
 * Fordert einen zeitlich begrenzten Zugang zu „Meine Mitgliedschaft" an (siehe `MemberAccessToken`).
 * Bewusst „best effort" und ohne erkennbaren Unterschied im Verhalten, ob die Kombination aus
 * E-Mail-Adresse und Geburtsdatum zu einem Mitglied gehört oder nicht: Es gibt immer einen Token
 * zurück (bei unpassenden Angaben einen nirgends gespeicherten), damit sich über diesen Weg nicht
 * herausfinden lässt, welche Kombinationen als Mitglied existieren. Das Geburtsdatum ist
 * zusätzlich zur E-Mail-Adresse nötig, weil eine E-Mail-Adresse in der Regel einen ganzen Haushalt
 * identifiziert (siehe `ReleaseMembershipApplicationUseCase`) — erst das Geburtsdatum grenzt auf
 * eine einzelne Person ein, deren Haushalt (`Member::$primaryMemberNumber`) dann den Zugang erhält.
 *
 * Der Token geht nur an den anfragenden Browser, die Mail enthält nur den sechsstelligen Code
 * (siehe `AccessCodeGeneratorInterface`) — beides zusammen öffnet den Zugang im selben Tab, ohne
 * Link und ohne Tab-Wechsel.
 *
 * Noch nicht eingelöste ältere Anfragen derselben Adresse werden dabei entfernt, damit ein Angreifer
 * durch wiederholtes Anfordern nicht mehrere Codes gleichzeitig durchprobieren kann.
 */
readonly class RequestMemberAccessUseCase
{
    private const int VALIDITY_MINUTES = 10;

    public function __construct(
        private MemberManagerInterface $members,
        private MemberAccessTokenManagerInterface $tokens,
        private SecureTokenGeneratorInterface $tokenGenerator,
        private AccessCodeGeneratorInterface $codeGenerator,
        private AccessCodeHasher $codeHasher,
        private IdentifierGeneratorInterface $identifierGenerator,
        private ClockInterface $clock,
        private NotificationMailer $notificationMailer,
        private LoggerInterface $logger,
        private MemberPayerGroupResolver $payerGroups,
    ) {
    }

    public function execute(string $email, string $birthDate): MemberAccessRequestResponse
    {
        $rawToken = $this->tokenGenerator->generate();
        $this->issue($rawToken, $email, $birthDate);

        return new MemberAccessRequestResponse($rawToken, self::VALIDITY_MINUTES);
    }

    private function issue(string $rawToken, string $email, string $birthDate): void
    {
        $email = mb_strtolower(trim($email));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $parsedBirthDate = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($birthDate));
        if ($parsedBirthDate === false) {
            return;
        }

        try {
            $match = $this->matchingMember($email, $parsedBirthDate);
            if ($match === null) {
                return;
            }

            $code = $this->codeGenerator->generate();
            $this->tokens->deletePendingForEmail($email);
            $expiresAt = $this->clock->now()->modify('+'.self::VALIDITY_MINUTES.' minutes');
            $this->tokens->save(new MemberAccessToken(
                id: $this->identifierGenerator->generate(),
                email: $email,
                tokenHash: hash('sha256', $rawToken),
                expiresAt: $expiresAt,
                primaryMemberNumber: $match->primaryMemberNumber,
                codeHash: $this->codeHasher->hash($code),
                payerMemberId: $this->payerGroups->payerIdOf($match),
            ));

            $this->notificationMailer->sendTo($email, MailTemplateKey::MemberAccessCode, [
                'code' => $code,
                'gueltig_minuten' => (string) self::VALIDITY_MINUTES,
                'vereinsname' => AssociationName::CURRENT,
            ]);
        } catch (\Throwable $exception) {
            $this->logger->error('Zugangscode für "Meine Mitgliedschaft" konnte nicht erstellt/versendet werden: {message}', [
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Ein Mitglied mit dieser E-Mail-Adresse, in dessen Zahlergruppe (der Zahler und alle, für die
     * er zahlt, siehe `MemberPayerGroupResolver`) jemand das angegebene Geburtsdatum hat — nicht
     * zwingend dieselbe Person: Eltern können so mit ihrer Adresse und dem Geburtsdatum eines Kindes
     * anfragen und umgekehrt. Die Adresse allein reicht nicht, weil sie i. d. R. einen ganzen
     * Haushalt identifiziert; erst das Geburtsdatum entscheidet bei gemeinsamer Adresse, welcher
     * Zahler gemeint ist.
     *
     * Zugang gibt es nur, solange in der Gruppe noch jemand aktiv ist — auch für einen ausgetretenen
     * Zahler, der weiter für seine Kinder zahlt; angezeigt werden dann nur die aktiven Mitglieder
     * (siehe `ResolveMemberAccessSessionUseCase`). Da dieser Endpunkt für passende wie nicht
     * passende Kombinationen dieselbe Antwort gibt (siehe Klassenkommentar), bleibt der Unterschied
     * nach außen unsichtbar.
     */
    private function matchingMember(string $email, \DateTimeImmutable $birthDate): ?Member
    {
        $now = $this->clock->now();
        foreach ($this->members->findByEmail($email) as $member) {
            $group = $this->payerGroup($member);
            $birthDateMatches = array_any($group, static fn (Member $candidate): bool => $candidate->birthDate->format('Y-m-d') === $birthDate->format('Y-m-d'));
            if ($birthDateMatches && array_any($group, static fn (Member $candidate): bool => $candidate->isActive($now))) {
                return $member;
            }
        }

        return null;
    }

    /**
     * @return list<Member>
     */
    private function payerGroup(Member $member): array
    {
        $group = $this->payerGroups->members($this->payerGroups->payerIdOf($member));
        foreach ($group as $groupMember) {
            if ($groupMember->id === $member->id) {
                return $group;
            }
        }

        return [$member, ...$group];
    }
}
