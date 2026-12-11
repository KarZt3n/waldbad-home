<?php

namespace App\UI\Membership\MemberAccess\Http;

use App\Logic\Membership\Cancellation\UseCase\SubmitMemberCancellationUseCase;
use App\Logic\Membership\MemberAccess\Dto\MemberAccessSessionResponse;
use App\Logic\Membership\MemberAccess\Dto\MemberSelfServiceResponse;
use App\Logic\Membership\MemberAccess\UseCase\RequestMemberAccessUseCase;
use App\Logic\Membership\MemberAccess\Exception\InvalidMemberAccessTokenException;
use App\Logic\Membership\MemberAccess\UseCase\EndMemberAccessSessionUseCase;
use App\Logic\Membership\MemberAccess\UseCase\ResolveMemberAccessSessionUseCase;
use App\Logic\Membership\MemberAccess\UseCase\SetMemberEmailConsentSelfServiceUseCase;
use App\Logic\Membership\MemberAccess\UseCase\UpdateMemberSelfServiceContactUseCase;
use App\Logic\Membership\MemberAccess\UseCase\VerifyMemberAccessCodeUseCase;
use App\Logic\Membership\MemberMessage\UseCase\SendMemberMessageUseCase;
use App\UI\Common\RateLimit\RateLimitMessage;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * „Meine Mitgliedschaft": Zugang per E-Mail-Adresse und Geburtsdatum anfordern (siehe
 * `RequestMemberAccessUseCase`) — der Token geht als Antwort an den anfragenden Browser, der
 * sechsstellige Code per Mail. Mit beidem wird einmalig angemeldet (`VerifyMemberAccessCodeUseCase`);
 * danach trägt ein httpOnly-Cookie die Sitzung, mit der die eigenen Mitgliedsdaten eingesehen
 * (`ResolveMemberAccessSessionUseCase`), eine Nachricht gesendet (`SendMemberMessageUseCase`),
 * Kontaktdaten und E-Mail-Einwilligung gepflegt (`UpdateMemberSelfServiceContactUseCase`,
 * `SetMemberEmailConsentSelfServiceUseCase`) und Mitgliedschaften gekündigt werden.
 *
 * Das Cookie ist `SameSite=Strict` und gilt nur für diese API: Anfragen von fremden Seiten tragen es
 * nicht mit, deshalb braucht es hier kein zusätzliches CSRF-Token.
 */
#[Route(self::PATH)]
readonly class PublicMemberAccessController
{
    private const string PATH = '/api/public/v1/member-access';
    private const string SESSION_COOKIE = 'member_access_session';

    public function __construct(
        private RateLimiterFactory $memberAccessRequestLimiter,
        private RateLimiterFactory $memberAccessSessionLimiter,
        private RateLimiterFactory $memberAccessCodeAccountLimiter,
        private RateLimiterFactory $memberMessageLimiter,
        private RateLimiterFactory $memberSelfServiceUpdateLimiter,
    ) {
    }

    /**
     * Fordert einen Zugangscode an. Antwortet absichtlich immer gleich, samt Token (auch wenn die
     * Kombination aus E-Mail-Adresse und Geburtsdatum zu keinem Mitglied gehört) — siehe
     * `RequestMemberAccessUseCase`. Neben dem Limit je IP gilt eines je E-Mail-Adresse (als Hash,
     * damit keine Adressen im Cache landen), unabhängig davon, ob es die Adresse gibt.
     */
    #[Route('/tokens', name: 'api_public_member_access_request', methods: ['POST'])]
    public function requestAccess(Request $request, RequestMemberAccessUseCase $useCase): JsonResponse
    {
        $email = trim($request->getPayload()->getString('email'));
        $birthDate = trim($request->getPayload()->getString('birthDate'));
        if ($email === '' || $birthDate === '') {
            throw new BadRequestHttpException('E-Mail-Adresse und Geburtsdatum sind erforderlich.');
        }

        $limit = $this->memberAccessRequestLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }
        $limit = $this->memberAccessCodeAccountLimiter->create(hash('sha256', mb_strtolower($email)))->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }

        $access = $useCase->execute($email, $birthDate);

        return new JsonResponse([
            'message' => 'Falls die Angaben zu einer Mitgliedschaft passen, haben wir dir soeben einen Code geschickt.',
            'accessToken' => $access->accessToken,
            'validMinutes' => $access->validMinutes,
        ], JsonResponse::HTTP_ACCEPTED);
    }

    /**
     * Meldet mit Token und dem Code aus der Mail an und setzt das Sitzungs-Cookie — ohne Unterschied
     * in der Fehlermeldung, was nicht passt.
     */
    #[Route('/sessions', name: 'api_public_member_access_login', methods: ['POST'])]
    public function logIn(Request $request, VerifyMemberAccessCodeUseCase $useCase): JsonResponse
    {
        $token = trim($request->getPayload()->getString('token'));
        $code = self::normalizedCode($request->getPayload()->getString('code'));
        if ($token === '' || $code === '') {
            throw new BadRequestHttpException('Token und Code sind erforderlich.');
        }

        $limit = $this->memberAccessSessionLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }

        $login = $useCase->execute($token, $code);
        $response = new JsonResponse(['expiresAt' => $login->expiresAt->format(\DateTimeInterface::ATOM)]);
        $response->headers->setCookie(Cookie::create(
            name: self::SESSION_COOKIE,
            value: $login->rawSessionToken,
            expire: $login->expiresAt,
            path: self::PATH,
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_STRICT,
        ));

        return $response;
    }

    /** Die Mitgliedsdaten der angemeldeten Sitzung. */
    #[Route('/session', name: 'api_public_member_access_session', methods: ['GET'])]
    public function session(Request $request, ResolveMemberAccessSessionUseCase $useCase): JsonResponse
    {
        return new JsonResponse($this->sessionToArray($useCase->execute(self::sessionToken($request))));
    }

    #[Route('/session', name: 'api_public_member_access_logout', methods: ['DELETE'])]
    public function logOut(Request $request, EndMemberAccessSessionUseCase $useCase): Response
    {
        $sessionToken = trim($request->cookies->getString(self::SESSION_COOKIE));
        if ($sessionToken !== '') {
            $useCase->execute($sessionToken);
        }
        $response = new Response(status: Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie(self::SESSION_COOKIE, self::PATH, secure: $request->isSecure(), httpOnly: true, sameSite: Cookie::SAMESITE_STRICT);

        return $response;
    }

    /**
     * Sendet eine Nachricht an den Verein, gebunden an ein über die Anmeldung erreichbares Mitglied.
     */
    #[Route('/messages', name: 'api_public_member_access_message', methods: ['POST'])]
    public function sendMessage(Request $request, SendMemberMessageUseCase $useCase): JsonResponse
    {
        $data = $request->getPayload();
        $sessionToken = self::sessionToken($request);
        $memberId = trim($data->getString('memberId'));
        $message = trim($data->getString('message'));
        if ($memberId === '' || $message === '') {
            throw new BadRequestHttpException('Mitglied und Nachricht sind erforderlich.');
        }
        if (mb_strlen($message) > 4000) {
            throw new BadRequestHttpException('Die Nachricht überschreitet die erlaubte Länge.');
        }

        $limit = $this->memberMessageLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }

        $useCase->execute($sessionToken, $memberId, $message);

        return new JsonResponse([
            'message' => 'Vielen Dank. Deine Nachricht wurde übermittelt.',
        ], JsonResponse::HTTP_ACCEPTED);
    }

    /**
     * Aktualisiert Vor-/Nachname, Anschrift und Kontaktdaten eines über die Anmeldung erreichbaren
     * Mitglieds; optional (`applyAddressToHousehold`) wird die neue Anschrift auf den ganzen
     * Haushalt übertragen.
     */
    #[Route('/member-updates', name: 'api_public_member_access_update_contact', methods: ['POST'])]
    public function updateContact(Request $request, UpdateMemberSelfServiceContactUseCase $useCase): JsonResponse
    {
        $data = $request->getPayload();
        $sessionToken = self::sessionToken($request);
        $memberId = trim($data->getString('memberId'));
        $firstName = trim($data->getString('firstName'));
        $lastName = trim($data->getString('lastName'));
        $street = trim($data->getString('street'));
        $postalCode = trim($data->getString('postalCode'));
        $city = trim($data->getString('city'));
        if ($memberId === '' || $firstName === '' || $lastName === '' || $street === '' || $postalCode === '' || $city === '') {
            throw new BadRequestHttpException('Vorname, Nachname und Anschrift sind erforderlich.');
        }

        $limit = $this->memberSelfServiceUpdateLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }

        $session = $useCase->execute(
            $sessionToken,
            $memberId,
            $firstName,
            $lastName,
            $street,
            $postalCode,
            $city,
            $data->get('phone') === null ? null : trim($data->getString('phone')),
            $data->get('email') === null ? null : trim($data->getString('email')),
            $data->getBoolean('applyAddressToHousehold'),
        );

        return new JsonResponse($this->sessionToArray($session));
    }

    /**
     * Setzt die E-Mail-Einwilligung eines über die Anmeldung erreichbaren Mitglieds — direkt, ohne
     * Doppel-Opt-in (siehe `SetMemberEmailConsentSelfServiceUseCase`).
     */
    #[Route('/email-consent', name: 'api_public_member_access_email_consent', methods: ['POST'])]
    public function setEmailConsent(Request $request, SetMemberEmailConsentSelfServiceUseCase $useCase): JsonResponse
    {
        $data = $request->getPayload();
        $sessionToken = self::sessionToken($request);
        $memberId = trim($data->getString('memberId'));
        if ($memberId === '') {
            throw new BadRequestHttpException('Das Mitglied ist erforderlich.');
        }

        $limit = $this->memberSelfServiceUpdateLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }

        $session = $useCase->execute($sessionToken, $memberId, $data->getBoolean('granted'));

        return new JsonResponse($this->sessionToArray($session));
    }

    /**
     * Kündigt die Mitgliedschaft eines über die Anmeldung erreichbaren Mitglieds; wirksam erst nach
     * Bestätigung durch die Mitgliederverwaltung (siehe `SubmitMemberCancellationUseCase`).
     */
    #[Route('/cancellations', name: 'api_public_member_access_cancellation', methods: ['POST'])]
    public function cancel(Request $request, SubmitMemberCancellationUseCase $useCase): JsonResponse
    {
        $data = $request->getPayload();
        $sessionToken = self::sessionToken($request);
        $memberIds = [];
        foreach ($data->all('memberIds') as $memberId) {
            if (!is_string($memberId) || trim($memberId) === '') {
                throw new BadRequestHttpException('Die ausgewählten Mitglieder sind ungültig.');
            }
            $memberIds[] = trim($memberId);
        }
        if ($memberIds === []) {
            throw new BadRequestHttpException('Bitte wähle mindestens ein Mitglied aus.');
        }

        $limit = $this->memberSelfServiceUpdateLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            $retryAfterSeconds = $limit->getRetryAfter()->getTimestamp() - time();
            throw new TooManyRequestsHttpException($retryAfterSeconds, RateLimitMessage::exceeded($retryAfterSeconds));
        }

        $successorMemberId = trim($data->getString('successorMemberId'));
        $contactRecipientMemberId = trim($data->getString('contactRecipientMemberId'));

        return new JsonResponse($this->sessionToArray($useCase->execute(
            $sessionToken,
            $memberIds,
            $successorMemberId === '' ? null : $successorMemberId,
            $contactRecipientMemberId === '' ? null : $contactRecipientMemberId,
        )));
    }

    private static function sessionToken(Request $request): string
    {
        $sessionToken = trim($request->cookies->getString(self::SESSION_COOKIE));
        if ($sessionToken === '') {
            throw new InvalidMemberAccessTokenException();
        }

        return $sessionToken;
    }

    /** Leerzeichen und Bindestriche, wie sie beim Kopieren aus der Mail entstehen können, zählen nicht. */
    private static function normalizedCode(string $code): string
    {
        return preg_replace('/[\s-]+/u', '', $code) ?? '';
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionToArray(MemberAccessSessionResponse $session): array
    {
        return [
            'email' => $session->email,
            'members' => array_map($this->memberToArray(...), $session->members),
            'contributionRatesValidFrom' => $session->contributionRatesValidFrom,
            'cancellationExitDate' => $session->cancellationExitDate,
            'workAssignmentCredit' => [
                'periodFrom' => $session->workAssignmentCredit->periodFrom,
                'periodTo' => $session->workAssignmentCredit->periodTo,
                'liableMemberCount' => $session->workAssignmentCredit->liableMemberCount,
                'totalSurchargeCents' => $session->workAssignmentCredit->totalSurchargeCents,
                'requiredHoursPerAssignment' => $session->workAssignmentCredit->requiredHoursPerAssignment,
                'creditPerHourCents' => $session->workAssignmentCredit->creditPerHourCents,
                'workedMinutes' => $session->workAssignmentCredit->workedMinutes,
                'creditCents' => $session->workAssignmentCredit->creditCents,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function memberToArray(MemberSelfServiceResponse $member): array
    {
        return [
            'id' => $member->id,
            'memberNumber' => $member->memberNumber,
            'primaryMemberNumber' => $member->primaryMemberNumber,
            'salutation' => $member->salutation,
            'firstName' => $member->firstName,
            'lastName' => $member->lastName,
            'birthDate' => $member->birthDate,
            'familyRole' => $member->familyRole,
            'street' => $member->street,
            'postalCode' => $member->postalCode,
            'city' => $member->city,
            'email' => $member->email,
            'phone' => $member->phone,
            'emailConsent' => $member->emailConsent,
            'function' => $member->function,
            'active' => $member->active,
            'joinedAt' => $member->joinedAt,
            'leftAt' => $member->leftAt,
            'contributionLiable' => $member->contributionLiable,
            'contributionCategoryLabel' => $member->contributionCategoryLabel,
            'contributionAmountCents' => $member->contributionAmountCents,
            'workAssignmentSurchargeCents' => $member->workAssignmentSurchargeCents,
            'paymentMethod' => $member->paymentMethod,
            'paymentInterval' => $member->paymentInterval,
            'paymentDay' => $member->paymentDay,
            'payerName' => $member->payerName,
            'pendingCancellationExitDate' => $member->pendingCancellationExitDate,
            'payerId' => $member->payerId,
        ];
    }
}
