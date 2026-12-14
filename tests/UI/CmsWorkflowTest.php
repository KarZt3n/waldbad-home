<?php

namespace App\Tests\UI;

use App\Logic\Content\Site\UseCase\InitializeSiteUseCase;
use App\Logic\Content\Page\Query\ListPagesQuery;
use App\Logic\IdentityAccess\User\Dto\CreateUserRequest;
use App\Logic\IdentityAccess\User\Model\CmsModule;
use App\Logic\IdentityAccess\User\Model\ModuleAccess;
use App\Logic\IdentityAccess\User\Model\ModuleRole;
use App\Logic\IdentityAccess\User\Model\PageAccess;
use App\Logic\IdentityAccess\User\Model\PageAccessRole;
use App\Logic\IdentityAccess\User\Model\Role;
use App\Logic\IdentityAccess\User\UseCase\CreateUserUseCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use App\UI\Guestbook\Entry\Cli\ImportPublishedGuestbookEntriesCommand;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\Tests\Support\FixedAccessCodeGenerator;
use App\Tests\Support\FixedSecureTokenGenerator;

final class CmsWorkflowTest extends WebTestCase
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
    }

    public function testPublishedStarterPageIsAvailableThroughPublicApi(): void
    {
        $initialize = self::getContainer()->get(InitializeSiteUseCase::class);
        if (!$initialize instanceof InitializeSiteUseCase) {
            throw new \LogicException('Die Site-Initialisierung ist im Testcontainer nicht verfügbar.');
        }
        $initialize->execute();

        $this->client->request('GET', '/api/public/v1/pages/startseite');

        self::assertResponseIsSuccessful();
        $page = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($page);
        self::assertSame('startseite', $page['slug']);
        self::assertSame('published', $page['status']);

        $this->client->request('GET', '/api/public/v1/pages/impressum');
        self::assertResponseIsSuccessful();
        $imprint = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($imprint);
        self::assertSame('Impressum', $imprint['title']);
        self::assertFalse($imprint['showInNavigation']);

        $this->client->request('GET', '/api/public/v1/navigation');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('"slug":"impressum"', $this->responseContent());

        $this->client->request('GET', '/api/public/v1/pages/unterstuetzer');
        self::assertResponseIsSuccessful();
        $supporters = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($supporters);
        self::assertSame('Unterstützer', $supporters['title']);
        self::assertIsArray($supporters['blocks']);
        self::assertCount(6, $supporters['blocks']);
        self::assertIsArray($supporters['blocks'][2]);
        self::assertSame('/uploads/media/supporter-dlrg-borkheide.png', $supporters['blocks'][2]['mediaUrl']);
        self::assertIsArray($supporters['blocks'][5]);
        self::assertSame('https://www.hdsports.de/', $supporters['blocks'][5]['linkUrl']);
    }

    public function testPublicMessagesRemainPrivateUntilModerated(): void
    {
        $this->client->jsonRequest('POST', '/api/public/v1/guestbook-entries', [
            'displayName' => 'Badegast',
            'email' => 'gast@example.test',
            'message' => 'Ein wunderschöner Badetag.',
        ]);
        self::assertResponseStatusCodeSame(202);

        $this->client->request('GET', '/api/public/v1/guestbook-entries');
        self::assertResponseIsSuccessful();
        $entries = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($entries);
        self::assertSame([], $entries['items']);

        $this->client->jsonRequest('POST', '/api/public/v1/contact-requests', [
            'name' => 'Erika Musterfrau',
            'email' => 'erika@example.test',
            'subject' => 'Öffnungszeit',
            'message' => 'Wann beginnt die Saison?',
            'privacyAccepted' => true,
        ]);
        self::assertResponseStatusCodeSame(202);
    }

    /** Neue Kontaktanfragen und Gästebucheinträge werden mit Direktlink in die Redaktion gemeldet. */
    public function testContactRequestAndGuestbookEntryNotifyConfiguredRecipients(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'admin@example.test',
            displayName: 'Admin',
            roles: [Role::SuperAdmin],
            moduleAccess: self::allModuleAccess(),
        ));
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'admin@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsString($login['csrfToken']);
        foreach (['contact_request_submitted' => 'kontakt@example.test', 'guestbook_entry_submitted' => 'gaestebuch@example.test'] as $event => $recipient) {
            $this->client->jsonRequest('PUT', '/api/admin/v1/email-settings/notifications/'.$event, ['recipients' => [$recipient]], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
            self::assertResponseIsSuccessful();
        }

        $this->client->jsonRequest('POST', '/api/public/v1/contact-requests', [
            'name' => 'Erika Musterfrau',
            'email' => 'erika@example.test',
            'subject' => 'Öffnungszeit',
            'message' => 'Wann beginnt die Saison?',
            'privacyAccepted' => true,
        ]);
        self::assertResponseStatusCodeSame(202);
        $contactRequest = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($contactRequest);
        self::assertIsString($contactRequest['id']);
        self::assertQueuedEmailCount(1);
        $contactMail = self::getMailerMessage();
        self::assertNotNull($contactMail);
        self::assertEmailAddressContains($contactMail, 'To', 'kontakt@example.test');
        self::assertEmailHeaderSame($contactMail, 'Subject', 'Neue Kontaktanfrage: Öffnungszeit');
        self::assertEmailTextBodyContains($contactMail, 'Erika Musterfrau (erika@example.test) hat über das Kontaktformular geschrieben.');
        self::assertEmailTextBodyContains($contactMail, 'Wann beginnt die Saison?');
        self::assertEmailTextBodyContains($contactMail, '/admin/kontakt-feedback/kontaktanfragen/'.$contactRequest['id']);

        $csrf = ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']];
        $this->client->jsonRequest('POST', '/api/admin/v1/contact-requests/'.$contactRequest['id'].'/status/in_progress', [], $csrf);
        self::assertResponseStatusCodeSame(404);
        $this->client->jsonRequest('POST', '/api/admin/v1/contact-requests/'.$contactRequest['id'].'/status/resolved', [], $csrf);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"status":"resolved"', $this->responseContent());
        $this->client->jsonRequest('DELETE', '/api/admin/v1/contact-requests/'.$contactRequest['id'], [], $csrf);
        self::assertResponseStatusCodeSame(204);
        $this->client->jsonRequest('DELETE', '/api/admin/v1/contact-requests/'.$contactRequest['id'], [], $csrf);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/admin/v1/contact-requests');
        self::assertStringNotContainsString($contactRequest['id'], $this->responseContent());

        $this->client->jsonRequest('POST', '/api/public/v1/guestbook-entries', [
            'displayName' => 'Badegast',
            'email' => '',
            'message' => 'Ein wunderschöner Badetag.',
        ]);
        self::assertResponseStatusCodeSame(202);
        $guestbookEntry = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($guestbookEntry);
        self::assertIsString($guestbookEntry['id']);
        self::assertQueuedEmailCount(1);
        $guestbookMail = self::getMailerMessage();
        self::assertNotNull($guestbookMail);
        self::assertEmailAddressContains($guestbookMail, 'To', 'gaestebuch@example.test');
        self::assertEmailHeaderSame($guestbookMail, 'Subject', 'Neuer Gästebucheintrag von Badegast');
        self::assertEmailTextBodyContains($guestbookMail, 'Ein wunderschöner Badetag.');
        self::assertEmailTextBodyContains($guestbookMail, 'E-Mail: –');
        self::assertEmailTextBodyContains($guestbookMail, '/admin/kontakt-feedback/gaestebuch/'.$guestbookEntry['id']);
    }

    public function testAdminRoleAlwaysHasFullAccessRegardlessOfStoredModuleAccess(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'module-super-admin@example.test',
            displayName: 'Module Super Admin',
            roles: [Role::SuperAdmin],
            moduleAccess: self::allModuleAccess(),
        ));
        $limitedUser = $createUser->execute(new CreateUserRequest(
            email: 'page-admin@example.test',
            displayName: 'Page Admin',
            roles: [Role::Admin],
            moduleAccess: [new ModuleAccess(CmsModule::Pages, ModuleRole::Viewer)],
        ));

        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'module-super-admin@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsString($login['csrfToken']);

        $this->client->jsonRequest('PUT', '/api/admin/v1/users/'.$limitedUser->id.'/access', [
            'roles' => ['admin'],
            'moduleAccess' => ['pages' => 'viewer'],
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $updatedUser = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($updatedUser);
        // Der gespeicherte Modulzugriff bleibt exakt wie eingegeben – nur die abgeleiteten
        // Rechte des angemeldeten Nutzers werden auf „alles“ angehoben (siehe unten).
        self::assertSame(['pages' => 'viewer'], $updatedUser['moduleAccess']);

        $this->client->request('POST', '/api/auth/v1/logout');
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'page-admin@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $adminLogin = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($adminLogin);
        self::assertIsArray($adminLogin['user']);
        self::assertIsString($adminLogin['csrfToken']);
        // Admin- und Super-Admin-Konten sehen sich selbst immer mit vollem Zugriff auf jedes
        // Modul, unabhängig vom gespeicherten (hier bewusst minimalen) Modulzugriff.
        $expectedFullAccess = [];
        foreach (self::allModuleAccess() as $access) {
            $expectedFullAccess[$access->module->value] = $access->role->value;
        }
        self::assertSame($expectedFullAccess, $adminLogin['user']['moduleAccess']);
        $adminHeaders = ['HTTP_X_CSRF_TOKEN' => $adminLogin['csrfToken']];

        $this->client->request('GET', '/api/admin/v1/pages');
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/admin/v1/event-activities', [
            'name' => 'Von Admin trotz minimaler Zuweisung erlaubt',
            'description' => '',
            'active' => true,
        ], $adminHeaders);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/guestbook-entries');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/users');
        self::assertResponseIsSuccessful();
    }

    public function testModuleAccessStillRestrictsNonAdminUsers(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'page-only-editor@example.test',
            displayName: 'Page Only Editor',
            roles: [],
            moduleAccess: [new ModuleAccess(CmsModule::Pages, ModuleRole::Viewer)],
        ));

        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'page-only-editor@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsArray($login['user']);
        self::assertSame(['pages' => 'viewer'], $login['user']['moduleAccess']);
        self::assertIsString($login['csrfToken']);
        $headers = ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']];

        $this->client->request('GET', '/api/admin/v1/pages');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/event-activities');
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/admin/v1/event-activities', [
            'name' => 'Nicht erlaubt',
            'description' => '',
            'active' => true,
        ], $headers);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/admin/v1/guestbook-entries');
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/admin/v1/users');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCannotEditOrSuspendSuperAdmin(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $superAdmin = $createUser->execute(new CreateUserRequest(
            email: 'protected-super-admin@example.test',
            displayName: 'Protected Super Admin',
            roles: [Role::SuperAdmin],
            moduleAccess: [new ModuleAccess(CmsModule::UserManagement, ModuleRole::Editor)],
        ));
        $createUser->execute(new CreateUserRequest(
            email: 'restricted-admin@example.test',
            displayName: 'Restricted Admin',
            roles: [Role::Admin],
            moduleAccess: [new ModuleAccess(CmsModule::UserManagement, ModuleRole::Viewer)],
        ));

        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'restricted-admin@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsString($login['csrfToken']);
        $headers = ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']];

        $this->client->jsonRequest('PUT', '/api/admin/v1/users/'.$superAdmin->id.'/access', [
            'roles' => ['super_admin'],
            'moduleAccess' => ['user_management' => 'editor'],
        ], $headers);
        self::assertResponseStatusCodeSame(422);
        $editError = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($editError);
        self::assertIsArray($editError['error']);
        self::assertIsString($editError['error']['message']);
        self::assertStringContainsString('ausschließlich von einem Super-Administrator bearbeitet', $editError['error']['message']);

        $this->client->jsonRequest('POST', '/api/admin/v1/users/'.$superAdmin->id.'/suspend', [], $headers);
        self::assertResponseStatusCodeSame(422);
        $suspendError = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($suspendError);
        self::assertIsArray($suspendError['error']);
        self::assertIsString($suspendError['error']['message']);
        self::assertStringContainsString('ausschließlich von einem Super-Administrator gesperrt', $suspendError['error']['message']);
    }

    public function testModuleRolesSeparateReadAndEditAccess(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'module-editor@example.test',
            displayName: 'Module Editor',
            roles: [],
            moduleAccess: [
                new ModuleAccess(CmsModule::Pages, ModuleRole::Viewer),
                new ModuleAccess(CmsModule::Guestbook, ModuleRole::Editor),
            ],
        ));
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'module-editor@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsString($login['csrfToken']);

        $this->client->request('GET', '/api/admin/v1/pages');
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/admin/v1/pages/preview', [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/api/admin/v1/guestbook-entries');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/contact-requests');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPageSpecificRightsFilterListAndProtectMutations(): void
    {
        $initialize = self::getContainer()->get(InitializeSiteUseCase::class);
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        $listPages = self::getContainer()->get(ListPagesQuery::class);
        if (!$initialize instanceof InitializeSiteUseCase || !$createUser instanceof CreateUserUseCase || !$listPages instanceof ListPagesQuery) {
            throw new \LogicException('Die benötigten CMS-Dienste sind im Testcontainer nicht verfügbar.');
        }
        $initialize->execute();
        $allPages = $listPages->execute();
        self::assertGreaterThanOrEqual(2, count($allPages));
        $editorPage = $allPages[0];
        $publisherPage = $allPages[1];

        $createUser->execute(new CreateUserRequest(
            email: 'scoped-pages@example.test',
            displayName: 'Scoped Pages',
            roles: [],
            moduleAccess: [new ModuleAccess(CmsModule::Pages, ModuleRole::Viewer)],
            pageAccess: [
                new PageAccess($editorPage->id, PageAccessRole::Editor),
                new PageAccess($publisherPage->id, PageAccessRole::Publisher),
            ],
        ));

        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'scoped-pages@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsString($login['csrfToken']);
        self::assertIsArray($login['user']);
        $loginUser = $login['user'];
        self::assertIsArray($loginUser['pageAccess']);
        self::assertSame([
            $editorPage->id => 'editor',
            $publisherPage->id => 'publisher',
        ], $loginUser['pageAccess']);
        $headers = ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']];

        $this->client->request('GET', '/api/admin/v1/pages');
        self::assertResponseIsSuccessful();
        $pages = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($pages);
        self::assertSame(2, $pages['total']);
        self::assertIsArray($pages['items']);
        $pagesById = [];
        foreach ($pages['items'] as $page) {
            self::assertIsArray($page);
            self::assertIsString($page['id']);
            $pagesById[$page['id']] = $page;
        }
        $expectedIds = [$editorPage->id, $publisherPage->id];
        $actualIds = array_keys($pagesById);
        sort($expectedIds);
        sort($actualIds);
        self::assertSame($expectedIds, $actualIds);

        $editorPayload = $pagesById[$editorPage->id];
        self::assertIsString($editorPayload['title']);
        $editorPayload['title'] = $editorPayload['title'].' bearbeitet';
        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$editorPage->id, $editorPayload, $headers);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('POST', '/api/admin/v1/pages/'.$editorPage->id.'/publish', [], $headers);
        self::assertResponseStatusCodeSame(403);

        $publisherPayload = $pagesById[$publisherPage->id];
        self::assertIsString($publisherPayload['title']);
        $publisherPayload['title'] = $publisherPayload['title'].' veröffentlicht';
        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$publisherPage->id, $publisherPayload, $headers);
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/admin/v1/pages/'.$publisherPage->id.'/publish', [], $headers);
        self::assertResponseIsSuccessful();

        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $publisherPayload, $headers);
        self::assertResponseStatusCodeSame(403);
    }

    public function testPublishedGuestbookImportIsImmediatelyVisibleAndIdempotent(): void
    {
        $importCommand = self::getContainer()->get(ImportPublishedGuestbookEntriesCommand::class);
        if (!$importCommand instanceof ImportPublishedGuestbookEntriesCommand) {
            throw new \LogicException('Der Gästebuchimport ist im Testcontainer nicht verfügbar.');
        }

        $file = tempnam(sys_get_temp_dir(), 'guestbook-import-');
        if ($file === false) {
            throw new \RuntimeException('Die temporäre Importdatei konnte nicht angelegt werden.');
        }
        $importEntries = array_map(
            static fn (int $number): array => [
                'displayName' => 'Webmaster '.$number,
                'date' => sprintf('%02d.05.2004', $number),
                'time' => '20:20',
                'message' => 'Willkommen im Gästebuch '.$number.'.',
            ],
            range(1, 11),
        );
        file_put_contents($file, json_encode($importEntries, JSON_THROW_ON_ERROR));

        try {
            $command = new CommandTester($importCommand);
            self::assertSame(0, $command->execute(['file' => $file]));
            self::assertStringContainsString('11 Einträge importiert', $command->getDisplay());
            self::assertSame(0, $command->execute(['file' => $file]));
            self::assertStringContainsString('0 Einträge importiert, 11 bereits vorhanden', $command->getDisplay());
        } finally {
            unlink($file);
        }

        $this->client->request('GET', '/api/public/v1/guestbook-entries?limit=10');

        self::assertResponseIsSuccessful();
        $entries = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($entries);
        self::assertIsArray($entries['items']);
        self::assertCount(10, $entries['items']);
        self::assertSame(11, $entries['total']);
        $entry = $entries['items'][0];
        self::assertIsArray($entry);
        self::assertSame('Webmaster 11', $entry['displayName']);
        self::assertSame('Willkommen im Gästebuch 11.', $entry['message']);
        self::assertSame('2004-05-11T20:20:00+02:00', $entry['submittedAt']);

        $this->client->request('GET', '/api/public/v1/guestbook-entries?limit=10&offset=10');
        self::assertResponseIsSuccessful();
        $secondPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($secondPage);
        self::assertIsArray($secondPage['items']);
        self::assertCount(1, $secondPage['items']);
        self::assertSame(11, $secondPage['total']);
    }

    public function testAdminMutationRequiresValidSessionCsrfToken(): void
    {
        // Die öffentliche Helferanmeldung schließt 24 Stunden nach Beginn; die Termine liegen deshalb in der Zukunft.
        $eventDate = (new \DateTimeImmutable('+30 days'))->format('Y-m-d');
        $updatedEventDate = (new \DateTimeImmutable('+37 days'))->format('Y-m-d');
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'admin@example.test',
            displayName: 'Admin',
            roles: [Role::SuperAdmin],
            moduleAccess: self::allModuleAccess(),
        ));

        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'admin@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertArrayHasKey('csrfToken', $login);
        self::assertIsString($login['csrfToken']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-activities', [
            'name' => 'Aufbau',
            'description' => 'Tische und Bänke aufstellen.',
            'active' => true,
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(201);
        $createdActivity = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($createdActivity);
        self::assertIsString($createdActivity['id']);

        $page = [
            'title' => 'Testseite',
            'slug' => 'testseite',
            'navigationLabel' => 'Test',
            'parentId' => null,
            'blocks' => [
                [
                    'type' => 'rich_text',
                    'content' => '<p><strong>Fett</strong> und <font color="#ff0000" size="4">farbig</font><script>alert(1)</script></p>',
                    'actionButtons' => [[
                        'label' => 'Extern öffnen',
                        'url' => 'example.test/angebot',
                        'pageId' => null,
                    ]],
                ],
                [
                    'type' => 'custom_html',
                    'content' => '<p onclick="alert(1)">Sicherer <strong>Testinhalt</strong><script>alert(1)</script></p>',
                ],
                [
                    'type' => 'image_text',
                    'content' => 'Text neben dem Bild.',
                    'mediaUrl' => 'https://example.test/bild.jpg',
                    'mediaAlt' => 'Ein Testbild',
                    'mediaSource' => 'Foto: <strong>Waldbad-Team</strong>',
                    'layout' => 'image_right',
                    'imageWidthPercent' => 55,
                    'verticalAlignment' => 'top',
                    'textAlignment' => 'center',
                    'imageFit' => 'contain',
                    'actionButtons' => [[
                        'label' => 'Mehr zum Bild',
                        'url' => 'https://example.test/bildinfo',
                        'pageId' => null,
                    ]],
                ],
                [
                    'type' => 'image',
                    'content' => '',
                    'mediaUrl' => 'https://example.test/dekorativ.jpg',
                    'mediaAlt' => null,
                    'layout' => 'right',
                    'imageWidthPercent' => 65,
                    'actionButtons' => [[
                        'label' => 'Galerie öffnen',
                        'url' => 'https://example.test/galerie',
                        'pageId' => null,
                    ]],
                ],
                [
                    'type' => 'feature_collection',
                    'content' => 'Wir bieten unseren Besuchern',
                    'collectionColumns' => 3,
                    'collectionItems' => [[
                        'title' => '1000 m² Badeteich',
                        'content' => '<p>Viel Platz zum <strong>Schwimmen</strong>.<script>alert(1)</script></p>',
                        'mediaUrl' => 'https://example.test/badeteich.jpg',
                        'mediaAlt' => 'Badeteich im Waldbad',
                        'mediaSource' => 'Foto: <strong>Naturbad Borkheide e.V.</strong>',
                    ]],
                ],
                [
                    'type' => 'event',
                    'content' => '',
                    'eventTitle' => '<strong>Sommerfest</strong>',
                    'eventDate' => $eventDate,
                    'eventTime' => '14:00',
                    'eventIdentifier' => 'event-sommerfest-2026',
                    'eventHelpEnabled' => true,
                    'eventHelpButtonLabel' => 'Ich möchte helfen!',
                    'eventActivities' => [[
                        'activityId' => $createdActivity['id'],
                        'requiredHelpers' => 1,
                    ]],
                    'eventCallToActions' => [[
                        'label' => 'Weitere Informationen',
                        'url' => 'https://example.test/sommerfest',
                        'pageId' => null,
                    ]],
                    'mediaUrl' => null,
                    'mediaAlt' => null,
                ],
            ],
            'visible' => true,
            'showInNavigation' => true,
            'navigationPosition' => 1,
        ];

        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $page);
        self::assertResponseStatusCodeSame(403);

        $this->client->jsonRequest('POST', '/api/admin/v1/pages/preview', $page, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $preview = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($preview);
        self::assertSame('preview', $preview['id']);
        self::assertSame('draft', $preview['status']);

        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $page, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(201);
        $responseContent = $this->responseContent();
        self::assertStringNotContainsString('<script', $responseContent);
        self::assertStringNotContainsString('onclick', $responseContent);
        self::assertStringContainsString('\u003Cstrong\u003EFett\u003C\/strong\u003E', $responseContent);
        self::assertStringContainsString('color=\u0022#ff0000\u0022', $responseContent);
        self::assertStringContainsString('"layout":"image_right"', $responseContent);
        self::assertStringContainsString('"imageWidthPercent":55', $responseContent);
        self::assertStringContainsString('"verticalAlignment":"top"', $responseContent);
        self::assertStringContainsString('"textAlignment":"center"', $responseContent);
        self::assertStringContainsString('"imageFit":"contain"', $responseContent);
        self::assertStringContainsString('"actionButtons":[{"label":"Extern \u00f6ffnen","url":"https:\/\/example.test\/angebot","pageId":null}]', $responseContent);
        self::assertStringContainsString('"actionButtons":[{"label":"Mehr zum Bild","url":"https:\/\/example.test\/bildinfo","pageId":null}]', $responseContent);
        self::assertStringContainsString('"actionButtons":[{"label":"Galerie \u00f6ffnen","url":"https:\/\/example.test\/galerie","pageId":null}]', $responseContent);
        self::assertStringContainsString('"mediaSource":"Foto: Waldbad-Team"', $responseContent);
        self::assertStringContainsString('"layout":"right"', $responseContent);
        self::assertStringContainsString('"imageWidthPercent":65', $responseContent);
        self::assertStringContainsString('"type":"feature_collection"', $responseContent);
        self::assertStringContainsString('"collectionColumns":3', $responseContent);
        self::assertStringContainsString('"title":"1000 m\\u00b2 Badeteich"', $responseContent);
        self::assertStringContainsString('"mediaSource":"Foto: Naturbad Borkheide e.V."', $responseContent);
        self::assertStringContainsString('"eventTitle":"Sommerfest"', $responseContent);
        self::assertStringContainsString('"eventDate":"'.$eventDate.'"', $responseContent);
        self::assertStringContainsString('"eventTime":"14:00"', $responseContent);
        self::assertStringContainsString('"eventIdentifier":"event-sommerfest-2026"', $responseContent);
        self::assertStringContainsString('"eventHelpEnabled":true', $responseContent);
        self::assertStringContainsString('"eventCallToActions":[{"label":"Weitere Informationen","url":"https:\/\/example.test\/sommerfest","pageId":null}]', $responseContent);
        $createdPage = json_decode($responseContent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($createdPage);
        self::assertIsString($createdPage['id']);
        self::assertIsInt($createdPage['version']);
        self::assertSame('testseite', $createdPage['slug']);
        self::assertSame('draft', $createdPage['status']);

        $childPage = $page;
        $childPage['title'] = 'Test-Unterseite';
        $childPage['slug'] = 'test-unterseite';
        $childPage['navigationLabel'] = 'Unterseite';
        $childPage['parentId'] = $createdPage['id'];
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $childPage, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(201);
        $createdChild = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($createdChild);
        self::assertIsString($createdChild['id']);
        self::assertSame($createdPage['id'], $createdChild['parentId']);
        self::assertSame('testseite/test-unterseite', $createdChild['slug']);

        $this->client->jsonRequest('POST', sprintf('/api/admin/v1/pages/%s/publish', $createdPage['id']), [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $publishedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publishedPage);
        self::assertIsInt($publishedPage['version']);

        $this->client->request('GET', '/api/public/v1/pages/testseite');
        self::assertResponseIsSuccessful();
        $publicPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publicPage);
        self::assertSame('Testseite', $publicPage['title']);
        $publicBlocks = $publicPage['blocks'];
        self::assertIsArray($publicBlocks);
        $publicTextBlock = $publicBlocks[0];
        self::assertIsArray($publicTextBlock);
        $publicActionButtons = $publicTextBlock['actionButtons'];
        self::assertIsArray($publicActionButtons);
        $publicActionButton = $publicActionButtons[0];
        self::assertIsArray($publicActionButton);
        self::assertSame('https://example.test/angebot', $publicActionButton['url']);

        $eventReferencePayload = $page;
        $eventReferencePayload['title'] = 'Veranstaltungshinweis';
        $eventReferencePayload['slug'] = 'veranstaltungshinweis';
        $eventReferencePayload['navigationLabel'] = 'Veranstaltungshinweis';
        $eventReferencePayload['showInNavigation'] = false;
        $eventReferencePayload['blocks'] = [[
            'type' => 'event_reference',
            'content' => '',
            'embeddedPageId' => $createdPage['id'],
            'eventIdentifier' => 'event-sommerfest-2026',
            'mediaUrl' => 'https://example.test/veranstaltungshinweis.jpg',
            'mediaAlt' => 'Hinweis auf das Sommerfest',
            'layout' => 'image_right',
            'imageWidthPercent' => 65,
            'verticalAlignment' => 'top',
            'textAlignment' => 'center',
            'imageFit' => 'contain',
        ]];
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $eventReferencePayload, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(201);
        $eventReferencePage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($eventReferencePage);
        self::assertIsString($eventReferencePage['id']);
        $this->client->jsonRequest('POST', sprintf('/api/admin/v1/pages/%s/publish', $eventReferencePage['id']), [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/api/public/v1/pages/veranstaltungshinweis');
        self::assertResponseIsSuccessful();
        $publicEventReferencePage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publicEventReferencePage);
        self::assertIsArray($publicEventReferencePage['blocks']);
        self::assertIsArray($publicEventReferencePage['blocks'][0]);
        self::assertSame('event_reference', $publicEventReferencePage['blocks'][0]['type']);
        self::assertSame($createdPage['id'], $publicEventReferencePage['blocks'][0]['embeddedPageId']);
        self::assertSame('event-sommerfest-2026', $publicEventReferencePage['blocks'][0]['eventIdentifier']);
        self::assertSame('https://example.test/veranstaltungshinweis.jpg', $publicEventReferencePage['blocks'][0]['mediaUrl']);
        self::assertSame('Hinweis auf das Sommerfest', $publicEventReferencePage['blocks'][0]['mediaAlt']);
        self::assertSame('image_right', $publicEventReferencePage['blocks'][0]['layout']);
        self::assertSame(65, $publicEventReferencePage['blocks'][0]['imageWidthPercent']);
        self::assertSame('top', $publicEventReferencePage['blocks'][0]['verticalAlignment']);
        self::assertSame('center', $publicEventReferencePage['blocks'][0]['textAlignment']);
        self::assertSame('contain', $publicEventReferencePage['blocks'][0]['imageFit']);
        self::assertIsArray($publicEventReferencePage['referencedPages']);
        self::assertSame(
            [$createdPage['id']],
            array_map(static fn (mixed $referenced): mixed => is_array($referenced) ? $referenced['id'] : null, $publicEventReferencePage['referencedPages']),
            'Die Seite mit der Veranstaltung kommt gleich mit, statt einzeln nachgeladen zu werden.',
        );
        self::assertSame([], $publicEventReferencePage['imageSizes'], 'Externe Bilder haben keine bekannten Maße.');

        $draftPayload = $page;
        $draftPayload['title'] = 'Überarbeiteter Entwurf';
        $draftPayload['slug'] = 'testseite-neu';
        $draftPayload['navigationLabel'] = 'Neuer Navigationstitel';
        $draftPayload['blocks'][0]['content'] = '<p>Noch nicht veröffentlichter Inhalt</p>';
        $draftPayload['blocks'][5]['eventTitle'] = 'Sommerfest verschoben';
        $draftPayload['blocks'][5]['eventDate'] = $updatedEventDate;
        $draftPayload['blocks'][5]['eventTime'] = '16:30';
        $draftPayload['version'] = $publishedPage['version'];
        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$createdPage['id'], $draftPayload, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $draftPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($draftPage);
        self::assertSame('draft', $draftPage['status']);
        self::assertNotNull($draftPage['publishedAt']);

        $this->client->request('GET', '/api/public/v1/pages/testseite');
        self::assertResponseIsSuccessful();
        $lastPublishedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($lastPublishedPage);
        self::assertSame('Testseite', $lastPublishedPage['title']);
        self::assertStringNotContainsString('Noch nicht veröffentlichter Inhalt', $this->responseContent());
        $this->client->request('GET', '/api/public/v1/pages/testseite-neu');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/public/v1/navigation');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"label":"Test"', $this->responseContent());
        self::assertStringNotContainsString('Neuer Navigationstitel', $this->responseContent());

        $this->client->jsonRequest('POST', '/api/public/v1/event-help-requests', [
            'eventIdentifier' => 'event-sommerfest-2026',
            'firstName' => 'Erika',
            'lastName' => 'Musterfrau',
            'birthDate' => '1990-06-15',
            'message' => '<b>Ich helfe beim Aufbau.</b>',
            'activityIds' => [$createdActivity['id']],
            'privacyAccepted' => true,
        ]);
        self::assertResponseStatusCodeSame(202);
        $helperResponse = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($helperResponse);
        self::assertIsString($helperResponse['id']);

        $this->client->request('GET', '/api/admin/v1/event-help-requests');
        self::assertResponseIsSuccessful();
        $helpersWithCurrentEvent = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($helpersWithCurrentEvent);
        self::assertIsArray($helpersWithCurrentEvent['items']);
        self::assertIsArray($helpersWithCurrentEvent['items'][0]);
        self::assertSame('Sommerfest verschoben', $helpersWithCurrentEvent['items'][0]['eventTitle']);
        self::assertSame($updatedEventDate, $helpersWithCurrentEvent['items'][0]['eventDate']);
        self::assertSame('16:30', $helpersWithCurrentEvent['items'][0]['eventTime']);

        $this->client->request('GET', '/api/public/v1/event-activities/event-sommerfest-2026');
        self::assertResponseIsSuccessful();
        $availability = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($availability);
        self::assertIsArray($availability['items']);
        self::assertIsArray($availability['items'][0]);
        $availableActivity = $availability['items'][0];
        self::assertSame('Aufbau', $availableActivity['name']);
        self::assertSame(1, $availableActivity['requiredHelpers']);
        self::assertSame(1, $availableActivity['registeredHelpers']);

        $this->client->jsonRequest('POST', '/api/public/v1/event-help-requests', [
            'eventIdentifier' => 'event-sommerfest-2026',
            'firstName' => 'Max',
            'lastName' => 'Beispiel',
            'birthDate' => '1990-06-15',
            'message' => '',
            'activityIds' => [$createdActivity['id']],
            'privacyAccepted' => true,
        ]);
        self::assertResponseStatusCodeSame(422);
        $capacityError = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($capacityError);
        self::assertIsArray($capacityError['error']);
        self::assertSame('Eine ausgewählte Aktivität ist bereits vollständig belegt.', $capacityError['error']['message']);

        $this->client->jsonRequest('POST', sprintf('/api/admin/v1/pages/%s/publish', $createdPage['id']), [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $publishedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publishedPage);
        self::assertIsInt($publishedPage['version']);
        $this->client->request('GET', '/api/public/v1/pages/testseite');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/public/v1/pages/testseite-neu');
        self::assertResponseIsSuccessful();
        $republishedPublicPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($republishedPublicPage);
        self::assertSame('Überarbeiteter Entwurf', $republishedPublicPage['title']);

        $this->client->request('GET', '/api/admin/v1/event-help-requests');
        self::assertResponseIsSuccessful();
        $helpers = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($helpers);
        self::assertIsArray($helpers['items']);
        self::assertCount(1, $helpers['items']);
        self::assertIsArray($helpers['items'][0]);
        $helper = $helpers['items'][0];
        self::assertSame('Sommerfest verschoben', $helper['eventTitle']);
        self::assertSame($updatedEventDate, $helper['eventDate']);
        self::assertSame('16:30', $helper['eventTime']);
        self::assertSame('<b>Ich helfe beim Aufbau.</b>', $helper['message']);
        self::assertSame('new', $helper['status']);
        self::assertIsArray($helper['selectedActivities']);
        self::assertIsArray($helper['selectedActivities'][0]);
        self::assertSame('Aufbau', $helper['selectedActivities'][0]['name']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/participation', [
            'participated' => true,
            'intervals' => [
                ['fromTime' => '14:00', 'toTime' => '16:30'],
                ['fromTime' => '18:00', 'toTime' => '19:00'],
            ],
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $participatedHelper = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($participatedHelper);
        self::assertSame('participated', $participatedHelper['status']);
        self::assertSame(210, $participatedHelper['participationMinutes']);
        self::assertIsArray($participatedHelper['participationIntervals']);
        self::assertCount(2, $participatedHelper['participationIntervals']);
        self::assertIsArray($participatedHelper['selectedActivities']);
        self::assertIsArray($participatedHelper['selectedActivities'][0]);
        self::assertSame('Aufbau', $participatedHelper['selectedActivities'][0]['name']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/participation', [
            'participated' => true,
            'intervals' => [
                ['fromTime' => '14:00', 'toTime' => '16:30'],
                ['fromTime' => '18:00', 'toTime' => '19:00'],
                ['fromTime' => '20:00', 'toTime' => '21:00'],
            ],
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $editedHelper = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($editedHelper);
        self::assertSame(270, $editedHelper['participationMinutes']);
        self::assertIsArray($editedHelper['participationIntervals']);
        self::assertCount(3, $editedHelper['participationIntervals']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/participation', [
            'participated' => false,
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $absentHelper = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($absentHelper);
        self::assertSame('not_participated', $absentHelper['status']);
        self::assertSame(0, $absentHelper['participationMinutes']);
        self::assertSame([], $absentHelper['participationIntervals']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/check-in', [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(204);
        $presentHelper = $this->eventHelperById($helperResponse['id']);
        self::assertSame('present', $presentHelper['status']);
        self::assertIsArray($presentHelper['participationIntervals']);
        self::assertCount(1, $presentHelper['participationIntervals']);
        self::assertIsArray($presentHelper['participationIntervals'][0]);
        self::assertIsString($presentHelper['participationIntervals'][0]['fromTime']);
        self::assertContains(substr($presentHelper['participationIntervals'][0]['fromTime'], 3), ['00', '15', '30', '45']);
        self::assertNull($presentHelper['participationIntervals'][0]['toTime']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/check-in', [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/check-out', [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(204);
        $checkedOutHelper = $this->eventHelperById($helperResponse['id']);
        self::assertSame('participated', $checkedOutHelper['status']);
        self::assertIsInt($checkedOutHelper['participationMinutes']);
        self::assertGreaterThan(0, $checkedOutHelper['participationMinutes']);
        self::assertIsArray($checkedOutHelper['participationIntervals']);
        self::assertIsArray($checkedOutHelper['participationIntervals'][0]);
        self::assertIsString($checkedOutHelper['participationIntervals'][0]['toTime']);

        $this->client->jsonRequest('POST', '/api/admin/v1/event-help-requests/'.$helperResponse['id'].'/participation', [
            'participated' => true,
            'intervals' => [
                ['fromTime' => '14:00', 'toTime' => '16:30'],
                ['fromTime' => '18:00', 'toTime' => null],
            ],
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $manuallyPresentHelper = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manuallyPresentHelper);
        self::assertSame('present', $manuallyPresentHelper['status']);
        self::assertSame(150, $manuallyPresentHelper['participationMinutes']);
        $this->client->jsonRequest('POST', sprintf('/api/admin/v1/pages/%s/publish', $createdChild['id']), [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $publishedChild = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publishedChild);
        self::assertIsInt($publishedChild['version']);
        self::assertSame('testseite/test-unterseite', $publishedChild['slug']);
        self::assertTrue($publishedChild['visible']);
        $this->client->request('GET', '/api/public/v1/pages/id/'.$createdChild['id']);
        self::assertResponseIsSuccessful();
        $publishedChildById = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publishedChildById);
        self::assertSame('testseite/test-unterseite', $publishedChildById['slug']);
        $this->client->request('GET', '/api/public/v1/pages/testseite/test-unterseite');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/seite/testseite/test-unterseite');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/public/v1/navigation');
        self::assertResponseIsSuccessful();
        $navigation = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($navigation);
        self::assertIsArray($navigation['items']);
        self::assertCount(2, $navigation['items']);
        self::assertStringContainsString('"parentId":"'.$createdPage['id'].'"', $this->responseContent());

        $embeddedPagePayload = $page;
        $embeddedPagePayload['title'] = 'Seite mit Einbettung';
        $embeddedPagePayload['slug'] = 'seite-mit-einbettung';
        $embeddedPagePayload['navigationLabel'] = 'Einbettung';
        $embeddedPagePayload['blocks'] = [[
            'type' => 'embedded_page',
            'content' => '',
            'embeddedPageId' => $createdChild['id'],
        ]];
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $embeddedPagePayload, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(201);
        $embeddedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($embeddedPage);
        self::assertIsString($embeddedPage['id']);
        self::assertIsArray($embeddedPage['blocks']);
        self::assertIsArray($embeddedPage['blocks'][0]);
        self::assertSame($createdChild['id'], $embeddedPage['blocks'][0]['embeddedPageId']);
        $this->client->jsonRequest('POST', sprintf('/api/admin/v1/pages/%s/publish', $embeddedPage['id']), [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $publishedEmbeddedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($publishedEmbeddedPage);
        self::assertIsInt($publishedEmbeddedPage['version']);
        $this->client->request('GET', '/api/public/v1/pages/id/'.$createdChild['id']);
        self::assertResponseIsSuccessful();

        $selfEmbeddingPayload = $embeddedPagePayload;
        $selfEmbeddingPayload['blocks'][0]['embeddedPageId'] = $embeddedPage['id'];
        $selfEmbeddingPayload['version'] = $publishedEmbeddedPage['version'];
        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$embeddedPage['id'], $selfEmbeddingPayload, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(422);

        $cyclePayload = $page;
        $cyclePayload['parentId'] = $createdChild['id'];
        $cyclePayload['version'] = $publishedPage['version'];
        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$createdPage['id'], $cyclePayload, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseStatusCodeSame(422);

        $hiddenChildPayload = $childPage;
        $hiddenChildPayload['visible'] = false;
        $hiddenChildPayload['version'] = $publishedChild['version'];
        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$createdChild['id'], $hiddenChildPayload, ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $hiddenChild = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($hiddenChild);
        self::assertFalse($hiddenChild['visible']);
        $this->client->jsonRequest('POST', sprintf('/api/admin/v1/pages/%s/publish', $createdChild['id']), [], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/public/v1/pages/testseite/test-unterseite');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/api/public/v1/navigation');
        self::assertResponseIsSuccessful();
        $hiddenNavigation = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($hiddenNavigation);
        self::assertIsArray($hiddenNavigation['items']);
        self::assertCount(2, $hiddenNavigation['items']);
        $this->client->request('GET', '/api/admin/v1/pages');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('"visible":false', $this->responseContent());

        $temporaryImage = tempnam(sys_get_temp_dir(), 'waldbad-upload-');
        $imageContents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        if ($temporaryImage === false || $imageContents === false || file_put_contents($temporaryImage, $imageContents) === false) {
            throw new \RuntimeException('Das Testbild konnte nicht erzeugt werden.');
        }

        $oversizedTemporaryImage = tempnam(sys_get_temp_dir(), 'waldbad-upload-limit-');
        if ($oversizedTemporaryImage === false || file_put_contents($oversizedTemporaryImage, $imageContents) === false) {
            throw new \RuntimeException('Das Testbild für das Upload-Limit konnte nicht erzeugt werden.');
        }
        $this->client->request(
            method: 'POST',
            uri: '/api/admin/v1/media/images',
            files: ['image' => new UploadedFile($oversizedTemporaryImage, 'zu-gross.png', 'image/png', UPLOAD_ERR_INI_SIZE, true)],
            server: ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']],
        );
        self::assertResponseStatusCodeSame(400);
        self::assertStringContainsString('maximal 10 MB', $this->responseContent());
        if (is_file($oversizedTemporaryImage)) {
            unlink($oversizedTemporaryImage);
        }

        $this->client->request(
            method: 'POST',
            uri: '/api/admin/v1/media/images',
            parameters: ['source' => 'Foto: Waldbad-Team', 'convertToWebp' => '0'],
            files: ['image' => new UploadedFile($temporaryImage, 'waldbad.png', 'image/png', null, true)],
            server: ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']],
        );
        self::assertResponseStatusCodeSame(201);
        $storedImage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($storedImage);
        self::assertSame('image/png', $storedImage['mimeType']);
        self::assertSame(1, $storedImage['width']);
        self::assertSame(1, $storedImage['height']);
        self::assertIsString($storedImage['url']);
        self::assertSame('/uploads/media/waldbad.png', $storedImage['url']);
        self::assertSame('waldbad.png', $storedImage['originalName']);
        self::assertSame('Foto: Waldbad-Team', $storedImage['source']);
        $storedPath = dirname(__DIR__, 2).'/public'.$storedImage['url'];
        self::assertFileExists($storedPath);

        $this->client->request('GET', '/api/admin/v1/media/images');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString(str_replace('/', '\/', $storedImage['url']), $this->responseContent());
        self::assertStringContainsString('Foto: Waldbad-Team', $this->responseContent());

        $this->client->jsonRequest('PATCH', '/api/admin/v1/media/images/source', [
            'url' => $storedImage['url'],
            'source' => 'Illustration: Naturbad Borkheide e.V.',
        ], ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']]);
        self::assertResponseIsSuccessful();
        $updatedImage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($updatedImage);
        self::assertSame('Illustration: Naturbad Borkheide e.V.', $updatedImage['source']);
        self::assertFileDoesNotExist($storedPath.'.source.txt');

        $secondTemporaryImage = tempnam(sys_get_temp_dir(), 'waldbad-upload-');
        if ($secondTemporaryImage === false || file_put_contents($secondTemporaryImage, $imageContents) === false) {
            throw new \RuntimeException('Das zweite Testbild konnte nicht erzeugt werden.');
        }
        $this->client->request(
            method: 'POST',
            uri: '/api/admin/v1/media/images',
            parameters: ['convertToWebp' => '0'],
            files: ['image' => new UploadedFile($secondTemporaryImage, 'waldbad.png', 'image/png', null, true)],
            server: ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']],
        );
        self::assertResponseStatusCodeSame(201);
        $secondStoredImage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($secondStoredImage);
        self::assertSame('/uploads/media/waldbad-2.png', $secondStoredImage['url']);
        $secondStoredPath = dirname(__DIR__, 2).'/public'.$secondStoredImage['url'];
        self::assertFileExists($secondStoredPath);

        unlink($storedPath);
        unlink($secondStoredPath);
    }

    public function testPagesCanBeMovedDuplicatedAndDeletedSafely(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'structure-admin@example.test',
            displayName: 'Struktur-Admin',
            roles: [Role::SuperAdmin],
            moduleAccess: self::allModuleAccess(),
        ));
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'structure-admin@example.test']);
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => FixedAccessCodeGenerator::CODE]);
        self::assertResponseIsSuccessful();
        $login = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($login);
        self::assertIsString($login['csrfToken']);
        $headers = ['HTTP_X_CSRF_TOKEN' => $login['csrfToken']];

        $page = [
            'title' => 'Erste Seite',
            'slug' => 'erste-seite',
            'navigationLabel' => 'Erste Seite',
            'parentId' => null,
            'blocks' => [['type' => 'rich_text', 'content' => '<p>Inhalt</p>']],
            'visible' => true,
            'showInNavigation' => true,
            'navigationPosition' => 0,
            'seoTitle' => 'Erste Seite',
        ];
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $page, $headers);
        self::assertResponseStatusCodeSame(201);
        $firstPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($firstPage);
        self::assertIsString($firstPage['id']);

        $page['title'] = 'Zweite Seite';
        $page['slug'] = 'zweite-seite';
        $page['navigationLabel'] = 'Zweite Seite';
        $page['navigationPosition'] = 1;
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $page, $headers);
        self::assertResponseStatusCodeSame(201);
        $secondPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($secondPage);
        self::assertIsString($secondPage['id']);

        $this->client->jsonRequest('POST', '/api/admin/v1/pages/'.$secondPage['id'].'/move/up', [], $headers);
        self::assertResponseIsSuccessful();
        $movedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($movedPage);
        self::assertSame(0, $movedPage['navigationPosition']);

        $this->client->jsonRequest('POST', '/api/admin/v1/pages/'.$firstPage['id'].'/duplicate', [], $headers);
        self::assertResponseStatusCodeSame(201);
        $duplicate = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($duplicate);
        self::assertIsString($duplicate['id']);
        self::assertSame('erste-seite-kopie', $duplicate['slug']);
        self::assertSame('draft', $duplicate['status']);
        self::assertFalse($duplicate['visible']);
        self::assertFalse($duplicate['showInNavigation']);
        self::assertSame($firstPage['blocks'], $duplicate['blocks']);

        $this->client->jsonRequest('DELETE', '/api/admin/v1/pages/'.$duplicate['id'], [], $headers);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/admin/v1/pages');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString($duplicate['id'], $this->responseContent());

        $page['title'] = 'Unterseite';
        $page['slug'] = 'unterseite';
        $page['navigationLabel'] = 'Unterseite';
        $page['parentId'] = $secondPage['id'];
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $page, $headers);
        self::assertResponseStatusCodeSame(201);
        $subPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($subPage);
        self::assertSame('zweite-seite/unterseite', $subPage['slug']);

        $page['title'] = 'Verschiebbare Hauptseite';
        $page['slug'] = 'verschiebbare-hauptseite';
        $page['navigationLabel'] = 'Verschiebbare Hauptseite';
        $page['parentId'] = null;
        $this->client->jsonRequest('POST', '/api/admin/v1/pages', $page, $headers);
        self::assertResponseStatusCodeSame(201);
        $movablePage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($movablePage);
        self::assertIsString($movablePage['id']);
        self::assertIsInt($movablePage['version']);

        $this->client->jsonRequest('PUT', '/api/admin/v1/pages/'.$movablePage['id'].'/position', [
            'parentId' => $secondPage['id'],
            'navigationPosition' => 0,
            'version' => $movablePage['version'],
        ], $headers);
        self::assertResponseIsSuccessful();
        $reorderedPage = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($reorderedPage);
        self::assertSame($secondPage['id'], $reorderedPage['parentId']);
        self::assertSame(0, $reorderedPage['navigationPosition']);

        $this->client->jsonRequest('DELETE', '/api/admin/v1/pages/'.$secondPage['id'], [], $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Unterseiten', $this->responseContent());

        $initialize = self::getContainer()->get(InitializeSiteUseCase::class);
        if (!$initialize instanceof InitializeSiteUseCase) {
            throw new \LogicException('Die Site-Initialisierung ist im Testcontainer nicht verfügbar.');
        }
        $initialize->execute();
        $this->client->request('GET', '/api/admin/v1/pages');
        $pages = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($pages);
        self::assertIsArray($pages['items']);
        $startPage = array_values(array_filter($pages['items'], static fn (mixed $item): bool => is_array($item) && ($item['slug'] ?? null) === 'startseite'));
        self::assertCount(1, $startPage);
        $membershipPages = array_values(array_filter(
            $pages['items'],
            static fn (mixed $item): bool => is_array($item) && ($item['title'] ?? null) === 'Mitglied werden',
        ));
        self::assertCount(1, $membershipPages);
        self::assertSame('mitmachen/mitglied-werden', $membershipPages[0]['slug']);
        self::assertIsString($startPage[0]['id']);
        $this->client->jsonRequest('DELETE', '/api/admin/v1/pages/'.$startPage[0]['id'], [], $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Startseite', $this->responseContent());
    }

    /** @return array<array-key, mixed> */
    private function eventHelperById(string $id): array
    {
        $this->client->request('GET', '/api/admin/v1/event-help-requests');
        self::assertResponseIsSuccessful();
        $helpers = json_decode($this->responseContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($helpers);
        self::assertIsArray($helpers['items']);
        foreach ($helpers['items'] as $helper) {
            self::assertIsArray($helper);
            if (($helper['id'] ?? null) === $id) {
                return $helper;
            }
        }
        self::fail(sprintf('Helferanmeldung „%s" nicht gefunden.', $id));
    }

    private function responseContent(): string
    {
        $content = $this->client->getResponse()->getContent();
        if ($content === false) {
            throw new \RuntimeException('Die HTTP-Antwort besitzt keinen lesbaren Inhalt.');
        }

        return $content;
    }

    /**
     * @return list<ModuleAccess>
     */
    private static function allModuleAccess(): array
    {
        return array_map(
            static fn (CmsModule $module): ModuleAccess => new ModuleAccess(
                $module,
                $module === CmsModule::Pages ? ModuleRole::Publisher : ModuleRole::Editor,
            ),
            CmsModule::cases(),
        );
    }
}
