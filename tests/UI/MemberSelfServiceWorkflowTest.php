<?php

namespace App\Tests\UI;

use App\Logic\IdentityAccess\User\Dto\CreateUserRequest;
use App\Logic\IdentityAccess\User\Model\CmsModule;
use App\Logic\IdentityAccess\User\Model\ModuleAccess;
use App\Logic\IdentityAccess\User\Model\ModuleRole;
use App\Logic\IdentityAccess\User\Model\Role;
use App\Logic\IdentityAccess\User\UseCase\CreateUserUseCase;
use App\Data\Membership\ContributionRate\Entity\ContributionRateEntity;
use App\Data\Membership\Member\Entity\MemberNumberSequenceEntity;
use App\Logic\Membership\Cancellation\Service\CancellationExitDate;
use App\Tests\Support\FixedAccessCodeGenerator;
use App\Tests\Support\FixedSecureTokenGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

/**
 * End-to-End-Abdeckung für „Meine Mitgliedschaft" (`PublicMemberAccessController`,
 * `AdminMemberMessageController`): Zugang per E-Mail anfordern → über den (im Testumfeld über
 * `FixedSecureTokenGenerator`/`FixedAccessCodeGenerator` vorhersagbaren) Token + Code die
 * eigenen Daten einsehen → eine Nachricht senden → die Nachricht im Admin-Bereich wiederfinden.
 */
final class MemberSelfServiceWorkflowTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('Der EntityManager ist im Testcontainer nicht verfügbar.');
        }
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
        $this->seedContributionRates($entityManager);
        $entityManager->persist(new MemberNumberSequenceEntity(id: 1, nextValue: 1));
        $entityManager->flush();
    }

    /**
     * `SchemaTool::createSchema()` baut das Schema direkt aus den Entity-Mappings auf und führt
     * dabei keine Migrationen aus — die in `Version20260907120100` per `postUp()` eingefügten
     * Startwerte der Beitragssätze fehlen daher und müssen für die Tests hier nachgebildet werden
     * (sonst schlägt die automatische Beitragsermittlung bei der Mitgliedsanlage fehl).
     */
    private function seedContributionRates(EntityManagerInterface $entityManager): void
    {
        $rates = [
            ['individual_junior', 'Einzelperson Kind', 3000, 'yearly', 'individual', null, 20],
            ['individual_senior', 'Einzelperson Erwachsen', 5000, 'yearly', 'individual', 21, null],
            ['family_adult', 'Familie: Elternteil', 4000, 'yearly', 'family', null, null],
            ['family_child_paying', 'Familie: Kind (zahlend)', 3000, 'yearly', 'family', 4, 20],
            ['family_child_exempt', 'Familie: Kind (beitragsfrei)', 0, 'yearly', 'family', null, 3],
            ['work_assignment_surcharge', 'Arbeitseinsatz', 1500, 'yearly', null, 8, 65],
        ];
        foreach ($rates as $index => [$category, $label, $amountCents, $period, $personGroup, $minAge, $maxAge]) {
            $entityManager->persist(new ContributionRateEntity(
                id: sprintf('rate-%d', $index + 1),
                category: $category,
                label: $label,
                amountCents: $amountCents,
                period: $period,
                personGroup: $personGroup,
                minAge: $minAge,
                maxAge: $maxAge,
                pendingLabel: null,
                pendingAmountCents: null,
                pendingPeriod: null,
                pendingPersonGroup: null,
                pendingMinAge: null,
                pendingMaxAge: null,
                pendingValidFrom: null,
            ));
        }
    }

    /**
     * Der Token geht nur an den anfragenden Browser, die Mail enthält nur den Code (im Betreff und im
     * Text) und keinen Link mit Token.
     */
    public function testRequestReturnsTheTokenAndMailsOnlyTheCode(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'erika@example.test', 'birthDate' => '1990-06-15']);
        self::assertResponseStatusCodeSame(202);
        self::assertSame(FixedSecureTokenGenerator::TOKEN, $this->string($this->responseData(), 'accessToken'));

        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringStartsWith(FixedAccessCodeGenerator::CODE.' ', (string) $mail->getSubject());
        self::assertStringContainsString(FixedAccessCodeGenerator::CODE, (string) $mail->getTextBody());
        self::assertStringNotContainsString(FixedSecureTokenGenerator::TOKEN, (string) $mail->getTextBody());
        self::assertStringNotContainsString(FixedSecureTokenGenerator::TOKEN, (string) $mail->getHtmlBody());
    }

    /** Beim Kopieren aus der Mail entstandene Leerzeichen im Code stören nicht. */
    public function testCodeWithWhitespaceIsAccepted(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'erika@example.test', 'birthDate' => '1990-06-15']);

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => FixedSecureTokenGenerator::TOKEN,
            'code' => ' '.substr(FixedAccessCodeGenerator::CODE, 0, 3).' '.substr(FixedAccessCodeGenerator::CODE, 3).' ',
        ]);
        self::assertResponseIsSuccessful();
    }

    public function testFullFlowFromRequestingAccessToAnAdminSeeingTheMessage(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $memberId = $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');

        // 1. Zugang anfordern (öffentlich, keine Anmeldung).
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'erika@example.test', 'birthDate' => '1990-06-15']);
        self::assertResponseStatusCodeSame(202);

        // 2. Mit dem (im Testumfeld festen) Token + Code anmelden; das Sitzungs-Cookie ist httpOnly.
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => FixedSecureTokenGenerator::TOKEN,
            'code' => FixedAccessCodeGenerator::CODE,
        ]);
        self::assertResponseIsSuccessful();
        $cookie = $this->client->getCookieJar()->get('member_access_session', '/api/public/v1/member-access');
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('strict', $cookie->getSameSite());

        // 3. Die eigenen Daten über die Sitzung einsehen.
        $this->client->request('GET', '/api/public/v1/member-access/session');
        self::assertResponseIsSuccessful();
        $session = $this->responseData();
        self::assertSame('erika@example.test', $this->string($session, 'email'));
        $members = $this->arrayList($session, 'members');
        self::assertCount(1, $members);
        $member = $this->entry($members[0]);
        self::assertSame($memberId, $this->string($member, 'id'));
        self::assertSame('Erika', $this->string($member, 'firstName'));
        self::assertSame('Musterfrau', $this->string($member, 'lastName'));
        // Sensible Bankdaten dürfen über „Meine Mitgliedschaft" nicht sichtbar sein.
        self::assertArrayNotHasKey('iban', $member);
        self::assertArrayNotHasKey('accountHolder', $member);

        // 4. Eine Nachricht senden.
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/messages', [
            'memberId' => $memberId,
            'message' => 'Meine Telefonnummer hat sich geändert.',
        ]);
        self::assertResponseStatusCodeSame(202);

        // 5. Die Nachricht taucht im Admin-Bereich auf.
        $this->client->request('GET', '/api/admin/v1/member-messages', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $messages = $this->arrayList($this->responseData(), 'items');
        self::assertCount(1, $messages);
        $message = $this->entry($messages[0]);
        self::assertSame($memberId, $this->string($message, 'memberId'));
        self::assertSame('Erika Musterfrau', $this->string($message, 'memberName'));
        self::assertSame('Meine Telefonnummer hat sich geändert.', $this->string($message, 'message'));
        self::assertSame('new', $this->string($message, 'status'));
        $memberEmail = $this->string($message, 'memberEmail');
        $this->client->request('GET', '/api/admin/v1/membership-open-counts');
        self::assertSame(1, $this->responseData()['messages']);

        // 5. Die Verwaltung schreibt dem Mitglied eine Mail; der Status bleibt dabei unverändert.
        $messageId = $this->string($message, 'id');
        $this->client->jsonRequest('POST', '/api/admin/v1/member-messages/'.$messageId.'/reply', [
            'recipient' => $memberEmail,
            'subject' => 'Ihre Nachricht',
            'body' => 'Vielen Dank, wir haben die Telefonnummer aktualisiert.',
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(202);
        $this->client->jsonRequest('POST', '/api/admin/v1/member-messages/'.$messageId.'/reply', [
            'recipient' => 'keine-adresse',
            'subject' => 'Ihre Nachricht',
            'body' => 'Text',
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', '/api/admin/v1/member-messages/'.$messageId.'/status/resolved', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/membership-open-counts');
        self::assertSame(0, $this->responseData()['messages'], 'Erledigte Nachrichten zählen nicht mehr als offen.');
    }

    /**
     * Kein Unterschied im Verhalten, ob die E-Mail-Adresse zu einem Mitglied gehört oder nicht —
     * sonst ließe sich darüber herausfinden, welche Adressen als Mitglied existieren.
     */
    public function testSelfServiceChangeIsAttributedToTheMemberEvenWhileAnAdminIsLoggedIn(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $memberId = $this->createMember($csrfToken, 'erika@example.test');
        $this->logInAsMember();

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/member-updates', [
            'memberId' => $memberId,
            'firstName' => 'Erika',
            'lastName' => 'Musterfrau',
            'street' => 'Kirchanger 14',
            'postalCode' => '14822',
            'city' => 'Brück',
            'email' => 'erika@example.test',
        ]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/history', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $change = $this->entry($this->arrayList($this->responseData(), 'entries')[0]);
        self::assertSame('member', $this->string($change, 'actorType'));
        self::assertNull($change['actorDisplayName']);
        self::assertSame('self_service_update_contact', $this->string($change, 'action'));
        self::assertSame([['field' => 'city', 'oldValue' => 'Borkheide', 'newValue' => 'Brück']], $change['changes']);
    }

    public function testRequestingAccessForAnUnknownEmailRespondsTheSameWayButCreatesNoUsableToken(): void
    {
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'unknown@example.test', 'birthDate' => '1990-06-15']);
        self::assertResponseStatusCodeSame(202);
        $unknownEmailResponse = $this->responseData();
        $knownEmailMessage = $this->string($unknownEmailResponse, 'message');
        self::assertNotSame('', $this->string($unknownEmailResponse, 'accessToken'));

        $csrfToken = $this->loginAsSuperAdmin();
        $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'erika@example.test', 'birthDate' => '1990-06-15']);
        self::assertResponseStatusCodeSame(202);
        self::assertSame($knownEmailMessage, $this->string($this->responseData(), 'message'));
        self::assertSame(array_keys($unknownEmailResponse), array_keys($this->responseData()));

        // Da für die unbekannte Adresse nie ein Token gespeichert wurde, schlägt das Einlösen fehl.
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => 'never-issued-token',
            'code' => FixedAccessCodeGenerator::CODE,
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testResolvingAnUnknownTokenIsRejected(): void
    {
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => 'does-not-exist',
            'code' => FixedAccessCodeGenerator::CODE,
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Ein gültiger Token mit falschem Code wird genauso abgelehnt wie ein unbekannter Token. Nach
     * fünf falschen Codes ist der Zugang gesperrt — dann hilft auch der richtige Code nicht mehr.
     */
    public function testWrongCodesAreRejectedAndLockTheAccessAfterFiveAttempts(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'erika@example.test', 'birthDate' => '1990-06-15']);
        self::assertResponseStatusCodeSame(202);

        for ($attempt = 1; $attempt <= 5; ++$attempt) {
            $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
                'token' => FixedSecureTokenGenerator::TOKEN,
                'code' => '000000',
            ]);
            self::assertResponseStatusCodeSame(403);
        }

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => FixedSecureTokenGenerator::TOKEN,
            'code' => FixedAccessCodeGenerator::CODE,
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Die Anmeldung bestätigt nur den Zugriff auf die E-Mail-Adresse, nicht automatisch auf jedes
     * einzelne Mitglied dahinter.
     */
    public function testSendingAMessageForAMemberNotReachableThroughTheSessionIsRejected(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');
        $this->logInAsMember();

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/messages', [
            'memberId' => 'someone-elses-member-id',
            'message' => 'Text',
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    /**
     * Ohne Anmeldung gibt es keine Daten; nach dem Abmelden gilt die Sitzung nicht mehr, und Token
     * und Code lassen sich nicht ein zweites Mal einlösen.
     */
    public function testSessionIsRequiredAndEndsWithLogout(): void
    {
        $this->client->request('GET', '/api/public/v1/member-access/session');
        self::assertResponseStatusCodeSame(403);

        $csrfToken = $this->loginAsSuperAdmin();
        $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/');
        $this->logInAsMember();
        $this->client->request('GET', '/api/public/v1/member-access/session');
        self::assertResponseIsSuccessful();

        $this->client->request('DELETE', '/api/public/v1/member-access/session');
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/public/v1/member-access/session');
        self::assertResponseStatusCodeSame(403);

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => FixedSecureTokenGenerator::TOKEN,
            'code' => FixedAccessCodeGenerator::CODE,
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testNonAdministratorIsDeniedAccessToMemberMessages(): void
    {
        $csrfToken = $this->createUserAndLogin('member-messages-editor@example.test', [], [
            new ModuleAccess(CmsModule::MembershipApplications, ModuleRole::Editor),
        ]);

        $this->client->request('GET', '/api/admin/v1/member-messages', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/api/admin/v1/membership-open-counts');
        self::assertResponseIsSuccessful();
        self::assertSame(['applications' => 0, 'messages' => null, 'cancellations' => null], $this->responseData(), 'Bereiche ohne Leserecht bleiben ohne Zahl.');
    }

    /**
     * Kündigung über „Meine Mitgliedschaft“: Erika zahlt für ihren Sohn und ist Hauptmitglied, Paul
     * hat keine Kontaktdaten. Sie muss daher einen Nachfolger wählen, der auch ihre Kontaktdaten
     * übernimmt; wirksam wird die Kündigung erst mit der Bestätigung in der Mitgliederverwaltung.
     */
    /**
     * Werden alle auf einmal gekündigt, bleibt niemand übrig — eine Übergabe ist nicht nötig.
     */
    public function testCancellingTheWholeGroupAtOnceNeedsNoHandover(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $erikaId = $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/api/admin/v1/members/'.$erikaId, server: $headers);
        $erikaNumber = $this->string($this->responseData(), 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', [
            'primaryMemberNumber' => $erikaNumber, 'salutation' => 'mr', 'lastName' => 'Musterfrau', 'firstName' => 'Paul',
            'birthDate' => '2015-04-05', 'street' => 'Kirchanger 14', 'postalCode' => '14822', 'city' => 'Borkheide',
            'email' => null, 'phone' => null, 'familyRole' => 'child', 'joinedAt' => '2026-01-01', 'leftAt' => null,
            'function' => 'member', 'accountHolder' => null, 'iban' => null, 'bankName' => null, 'mandateReference' => null,
            'paymentMethod' => 'sepa_direct_debit', 'paymentInterval' => 'yearly', 'paymentDay' => 'first',
            'payerType' => 'other_member', 'payerMemberId' => $erikaId, 'nextBookingMonth' => null, 'nextBookingYear' => null,
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $paulId = $this->string($this->responseData(), 'id');
        $this->client->request('GET', '/');

        $this->logInAsMember();
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/cancellations', ['memberIds' => [$erikaId, $paulId]]);
        self::assertResponseIsSuccessful();
        self::assertNotNull($this->memberById($this->responseData(), $paulId)['pendingCancellationExitDate']);

        $this->client->request('GET', '/api/admin/v1/member-cancellations', server: $headers);
        $items = $this->arrayList($this->responseData(), 'items');
        self::assertCount(2, $items);
        foreach ($items as $item) {
            self::assertNull($this->entry($item)['successorName']);
            self::assertNull($this->entry($item)['contactRecipientName']);
        }
    }

    public function testCancellationIsPendingUntilConfirmedAndHandsOverPayerAndContact(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $erikaId = $this->createMember($csrfToken, 'erika@example.test');
        $this->client->request('GET', '/api/admin/v1/members/'.$erikaId, server: $headers);
        $erikaNumber = $this->string($this->responseData(), 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', [
            'primaryMemberNumber' => $erikaNumber, 'salutation' => 'mr', 'lastName' => 'Musterfrau', 'firstName' => 'Paul',
            'birthDate' => '2015-04-05', 'street' => 'Kirchanger 14', 'postalCode' => '14822', 'city' => 'Borkheide',
            'email' => null, 'phone' => null, 'familyRole' => 'child', 'joinedAt' => '2026-01-01', 'leftAt' => null,
            'function' => 'member', 'accountHolder' => null, 'iban' => null, 'bankName' => null, 'mandateReference' => null,
            'paymentMethod' => 'sepa_direct_debit', 'paymentInterval' => 'yearly', 'paymentDay' => 'first',
            'payerType' => 'other_member', 'payerMemberId' => $erikaId, 'nextBookingMonth' => null, 'nextBookingYear' => null,
        ], $headers);
        self::assertResponseStatusCodeSame(201);
        $paulId = $this->string($this->responseData(), 'id');
        $this->client->request('GET', '/');

        $this->logInAsMember();
        $this->client->request('GET', '/api/public/v1/member-access/session');
        self::assertResponseIsSuccessful();
        $session = $this->responseData();
        $expectedExitDate = CancellationExitDate::for(new \DateTimeImmutable())->format('Y-m-d');
        self::assertSame($expectedExitDate, $this->string($session, 'cancellationExitDate'));
        $erika = $this->memberById($session, $erikaId);
        self::assertSame($erikaId, $erika['payerId']);

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/cancellations', ['memberIds' => [$erikaId]]);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/cancellations', ['memberIds' => [$erikaId], 'successorMemberId' => $paulId]);
        self::assertResponseIsSuccessful();
        $erika = $this->memberById($this->responseData(), $erikaId);
        self::assertSame($expectedExitDate, $erika['pendingCancellationExitDate']);
        self::assertNull($erika['leftAt']);

        $this->client->jsonRequest('POST', '/api/public/v1/member-access/cancellations', ['memberIds' => [$erikaId], 'successorMemberId' => $paulId]);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/api/admin/v1/member-cancellations', server: $headers);
        $items = $this->arrayList($this->responseData(), 'items');
        self::assertCount(1, $items);
        $cancellation = $this->entry($items[0]);
        self::assertSame('open', $this->string($cancellation, 'status'));
        self::assertSame('Paul Musterfrau', $this->string($cancellation, 'successorName'));
        self::assertSame('Erika Musterfrau', $this->string($cancellation, 'requestedByName'));
        self::assertSame($erikaNumber, $this->string($cancellation, 'requestedByMemberNumber'));
        self::assertSame('Paul Musterfrau', $this->string($cancellation, 'contactRecipientName'));
        $this->client->request('GET', '/api/admin/v1/membership-open-counts', server: $headers);
        self::assertSame(1, $this->responseData()['cancellations']);

        $this->client->request('GET', '/api/admin/v1/overview', server: $headers);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"member_cancellations"', (string) $this->client->getResponse()->getContent());

        $this->client->jsonRequest('POST', '/api/admin/v1/member-cancellations/confirm', ['ids' => [$this->string($cancellation, 'id')]], $headers);
        self::assertResponseIsSuccessful();
        self::assertSame('confirmed', $this->string($this->entry($this->arrayList($this->responseData(), 'items')[0]), 'status'));
        $this->client->request('GET', '/api/admin/v1/membership-open-counts', server: $headers);
        self::assertSame(0, $this->responseData()['cancellations'], 'Bestätigte Kündigungen zählen nicht mehr als offen.');

        $this->client->request('GET', '/api/admin/v1/members/'.$erikaId, server: $headers);
        self::assertSame($expectedExitDate, $this->string($this->responseData(), 'leftAt'));
        $this->client->request('GET', '/api/admin/v1/members/'.$paulId, server: $headers);
        $paul = $this->responseData();
        self::assertSame('self_payer', $this->string($paul, 'payerType'));
        self::assertSame('erika@example.test', $this->string($paul, 'email'));
        self::assertSame($this->string($paul, 'memberNumber'), $this->string($paul, 'primaryMemberNumber'));

        $this->client->jsonRequest('POST', '/api/admin/v1/member-cancellations/confirm', ['ids' => [$this->string($cancellation, 'id')]], $headers);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('POST', '/api/admin/v1/member-cancellations/reject', ['ids' => []], $headers);
        self::assertResponseStatusCodeSame(400);
    }

    private function logInAsMember(): void
    {
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/tokens', ['email' => 'erika@example.test', 'birthDate' => '1990-06-15']);
        self::assertResponseStatusCodeSame(202);
        $this->client->jsonRequest('POST', '/api/public/v1/member-access/sessions', [
            'token' => FixedSecureTokenGenerator::TOKEN,
            'code' => FixedAccessCodeGenerator::CODE,
        ]);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<array-key, mixed> $session
     *
     * @return array<array-key, mixed>
     */
    private function memberById(array $session, string $id): array
    {
        foreach ($this->arrayList($session, 'members') as $member) {
            $member = $this->entry($member);
            if (($member['id'] ?? null) === $id) {
                return $member;
            }
        }
        self::fail(sprintf('Mitglied %s fehlt in der Sitzung.', $id));
    }

    private function createMember(string $csrfToken, string $email): string
    {
        $this->client->jsonRequest('POST', '/api/admin/v1/members', [
            'primaryMemberNumber' => null,
            'salutation' => 'ms',
            'lastName' => 'Musterfrau',
            'firstName' => 'Erika',
            'birthDate' => '1990-06-15',
            'street' => 'Kirchanger 14',
            'postalCode' => '14822',
            'city' => 'Borkheide',
            'email' => $email,
            'phone' => null,
            'familyRole' => 'none',
            'joinedAt' => '2026-01-01',
            'leftAt' => null,
            'function' => 'member',
            'accountHolder' => 'Erika Musterfrau',
            'iban' => 'DE89370400440532013000',
            'bankName' => 'Testbank',
            'mandateReference' => null,
            'paymentMethod' => 'sepa_direct_debit',
            'paymentInterval' => 'yearly',
            'paymentDay' => 'first',
            'payerType' => 'self_payer',
            'payerMemberId' => null,
            'nextBookingMonth' => null,
            'nextBookingYear' => null,
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        return $this->string($this->responseData(), 'id');
    }

    private function loginAsSuperAdmin(): string
    {
        return $this->createUserAndLogin('member-access-admin@example.test', [Role::SuperAdmin], [
            new ModuleAccess(CmsModule::MembershipApplications, ModuleRole::Editor),
        ]);
    }

    /**
     * @param list<Role> $roles
     * @param list<ModuleAccess> $moduleAccess
     */
    private function createUserAndLogin(string $email, array $roles, array $moduleAccess): string
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: $email,
            displayName: 'Test User',
            roles: $roles,
            moduleAccess: $moduleAccess,
        ));
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => $email]);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();

        return $this->string($this->responseData(), 'csrfToken');
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private function string(array $data, string $key): string
    {
        self::assertIsString($data[$key]);

        return $data[$key];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<mixed>
     */
    private function arrayList(array $data, string $key): array
    {
        self::assertIsArray($data[$key]);
        self::assertTrue(array_is_list($data[$key]));

        return $data[$key];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function entry(mixed $value): array
    {
        self::assertIsArray($value);

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function responseData(): array
    {
        $content = $this->client->getResponse()->getContent();
        if (!is_string($content)) {
            throw new \LogicException('Die Testantwort enthält keinen lesbaren Inhalt.');
        }
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data)) {
            throw new \LogicException('Die Testantwort enthält kein JSON-Objekt.');
        }

        $response = [];
        foreach ($data as $key => $value) {
            if (!is_string($key)) {
                throw new \LogicException('Die Testantwort enthält einen ungültigen Schlüssel.');
            }
            $response[$key] = $value;
        }

        return $response;
    }
}
