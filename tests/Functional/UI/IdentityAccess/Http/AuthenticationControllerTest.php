<?php

namespace App\Tests\Functional\UI\IdentityAccess\Http;

use App\Logic\IdentityAccess\User\Dto\CreateUserRequest;
use App\Logic\IdentityAccess\User\Model\CmsModule;
use App\Logic\IdentityAccess\User\Model\ModuleAccess;
use App\Logic\IdentityAccess\User\Model\ModuleRole;
use App\Logic\IdentityAccess\User\UseCase\CreateUserUseCase;
use App\Tests\Support\FixedAccessCodeGenerator;
use App\Tests\Support\FixedSecureTokenGenerator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AuthenticationControllerTest extends WebTestCase
{
    private const string EMAIL = 'redaktion@example.test';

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

    /** Unbekannte Adressen bekommen dieselbe Antwort samt Token — anmelden lässt sich damit nichts. */
    public function testUnknownAddressGetsTheSameAnswerButCannotLogIn(): void
    {
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'unbekannt@example.test']);
        self::assertResponseStatusCodeSame(202);
        $data = $this->responseData();
        self::assertSame(FixedSecureTokenGenerator::TOKEN, $data['accessToken']);
        self::assertSame(10, $data['validMinutes']);

        $this->logIn(FixedAccessCodeGenerator::CODE);
        self::assertResponseStatusCodeSame(401);
    }

    public function testLogsInOnlyWithTheCodeAndOnlyOnce(): void
    {
        $this->createUser();
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => self::EMAIL]);
        self::assertResponseStatusCodeSame(202);

        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN]);
        self::assertResponseStatusCodeSame(400);

        $this->logIn('000000');
        self::assertResponseStatusCodeSame(401);

        $this->logIn('482 913');
        self::assertResponseIsSuccessful();
        self::assertIsString($this->responseData()['csrfToken']);

        $this->logIn(FixedAccessCodeGenerator::CODE);
        self::assertResponseStatusCodeSame(401);
    }

    public function testFiveWrongCodesLockTheRequest(): void
    {
        $this->createUser();
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => self::EMAIL]);

        for ($attempt = 0; $attempt < 5; ++$attempt) {
            $this->logIn('000000');
            self::assertResponseStatusCodeSame(401);
        }

        $this->logIn(FixedAccessCodeGenerator::CODE);
        self::assertResponseStatusCodeSame(401);
    }

    private function logIn(string $code): void
    {
        $this->client->jsonRequest('POST', '/api/auth/v1/login', ['token' => FixedSecureTokenGenerator::TOKEN, 'code' => $code]);
    }

    private function createUser(): void
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: self::EMAIL,
            displayName: 'Redaktion',
            roles: [],
            moduleAccess: [new ModuleAccess(CmsModule::Pages, ModuleRole::Viewer)],
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function responseData(): array
    {
        $content = $this->client->getResponse()->getContent();
        self::assertIsString($content);
        $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $result = [];
        foreach ($data as $key => $value) {
            self::assertIsString($key);
            $result[$key] = $value;
        }

        return $result;
    }
}
