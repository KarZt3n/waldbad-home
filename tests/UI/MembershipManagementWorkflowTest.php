<?php

namespace App\Tests\UI;

use App\Data\Membership\ContributionRate\Entity\ContributionRateEntity;
use App\Data\Membership\Member\Entity\MemberEntity;
use App\Data\Membership\Member\Entity\MemberNumberSequenceEntity;
use App\Logic\Content\Extension\Model\PageExtension;
use App\Logic\Content\Extension\Model\PageExtensionTexts;
use App\Logic\IdentityAccess\User\Dto\CreateUserRequest;
use App\Logic\IdentityAccess\User\Model\CmsModule;
use App\Logic\IdentityAccess\User\Model\ModuleAccess;
use App\Logic\IdentityAccess\User\Model\ModuleRole;
use App\Logic\IdentityAccess\User\Model\Role;
use App\Logic\IdentityAccess\User\UseCase\CreateUserUseCase;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use App\Data\Membership\DirectDebit\Entity\DirectDebitRecordEntity;
use App\Data\Membership\WorkAssignmentRefund\Entity\WorkAssignmentRefundRecordEntity;
use App\Tests\Support\FixedAccessCodeGenerator;
use App\Tests\Support\FixedSecureTokenGenerator;

final class MembershipManagementWorkflowTest extends WebTestCase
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
     * Startwerte der Beitragssätze fehlen daher und müssen für die Tests hier nachgebildet werden.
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
            [null, 'Beitrittsgebühr Einzelperson', 1000, 'once', 'individual', null, null],
            [null, 'Beitrittsgebühr Familie', 2000, 'once', 'family', null, null],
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
        $entityManager->flush();
    }

    public function testMemberCanBeCreatedEditedCommentedAndRecalculated(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $member = $this->responseData();
        $memberNumber = $this->string($member, 'memberNumber');
        $memberId = $this->string($member, 'id');
        self::assertMatchesRegularExpression('/^Bad-\d{5}$/', $memberNumber);
        self::assertSame($memberNumber, $member['primaryMemberNumber']);
        self::assertSame('individual_senior', $member['contributionCategory']);
        self::assertSame(5000, $member['contributionAmountCents']);
        self::assertSame(1500, $member['workAssignmentSurchargeCents']);
        $oneTimeCharges = $this->arrayList($member, 'oneTimeCharges');
        self::assertCount(1, $oneTimeCharges);
        $joiningFee = $oneTimeCharges[0];
        self::assertIsArray($joiningFee);
        self::assertSame('Beitrittsgebühr Einzelperson', $joiningFee['label']);
        self::assertSame(1000, $joiningFee['amountCents']);

        $this->client->request('GET', '/api/admin/v1/members', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->responseData()['total']);
        $listEntry = $this->arrayList($this->responseData(), 'items')[0];
        self::assertIsArray($listEntry);
        self::assertSame(
            ['id', 'memberNumber', 'primaryMemberNumber', 'lastName', 'firstName', 'birthDate', 'street', 'city', 'leftAt', 'active'],
            array_keys($listEntry),
            'Die Tabelle bekommt nur ihre Spalten; Bank-, Kontakt- und Beitragsdaten lädt erst das Öffnen.',
        );
        self::assertSame($member['id'], $listEntry['id']);
        self::assertSame($memberNumber, $listEntry['memberNumber']);
        self::assertTrue($listEntry['active']);

        $update = $this->validMember();
        $update['memberNumber'] = $memberNumber;
        $update['primaryMemberNumber'] = $member['primaryMemberNumber'];
        $update['mandateReference'] = $member['mandateReference'];
        $update['mandateValidFrom'] = $member['mandateValidFrom'];
        $update['nextBookingMonth'] = $member['nextBookingMonth'];
        $update['nextBookingYear'] = $member['nextBookingYear'];
        $update['version'] = $member['version'];
        $update['city'] = 'Brück';
        $this->client->jsonRequest('PUT', '/api/admin/v1/members/'.$memberId, $update, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame('Brück', $this->responseData()['city']);

        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$memberId.'/remarks', ['text' => 'Karte ausgestellt.'], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $withRemark = $this->responseData();
        $remarks = $this->arrayList($withRemark, 'remarks');
        self::assertCount(1, $remarks);
        $firstRemark = $remarks[0];
        self::assertIsArray($firstRemark);
        self::assertSame('Karte ausgestellt.', $firstRemark['text']);
        self::assertSame('Membership Admin', $firstRemark['authorDisplayName']);

        $this->client->request('POST', '/api/admin/v1/members/'.$memberId.'/recalculate-contribution', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame('individual_senior', $this->responseData()['contributionCategory']);

        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/history', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $entries = $this->arrayList($this->responseData(), 'entries');
        $edit = $entries[0];
        self::assertIsArray($edit);
        self::assertSame('updated', $edit['kind']);
        self::assertSame('user', $edit['actorType']);
        self::assertSame('Membership Admin', $edit['actorDisplayName']);
        self::assertSame('update_member', $edit['action']);
        self::assertSame([['field' => 'city', 'oldValue' => 'Borkheide', 'newValue' => 'Brück']], $edit['changes'], 'Bemerkung und Neuberechnung mit unverändertem Ergebnis erzeugen keinen Eintrag.');
        $oldest = $entries[count($entries) - 1];
        self::assertIsArray($oldest);
        self::assertSame('created', $oldest['kind']);
        self::assertSame('create_member', $oldest['action']);
    }

    public function testMemberCannotBeDeletedWhileAnotherMemberPaysThroughItButCanAfterwards(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $payerId = $this->string($this->responseData(), 'id');

        $dependent = $this->validMember();
        $dependent['firstName'] = 'Deps';
        $dependent['payerType'] = 'other_member';
        $dependent['payerMemberId'] = $payerId;
        $dependent['accountHolder'] = null;
        $dependent['iban'] = null;
        $dependent['bankName'] = null;
        $dependent['mandateReference'] = null;
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $dependent, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $dependentId = $this->string($this->responseData(), 'id');

        $this->client->request('DELETE', '/api/admin/v1/members/'.$payerId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('zahlen über dieses Mitglied', $this->string($this->arrayData($this->responseData(), 'error'), 'message'));

        $this->client->request('DELETE', '/api/admin/v1/members/'.$dependentId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('DELETE', '/api/admin/v1/members/'.$payerId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/admin/v1/members', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->responseData()['total']);
    }

    public function testMemberCannotBeDeletedWhileUsedAsPrimaryMemberNumberButCanAfterwards(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $head = $this->validMember();
        $head['familyRole'] = 'head';
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $head, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $headMember = $this->responseData();
        $headMemberId = $this->string($headMember, 'id');

        // Bewusst als Selbstzahler (statt über den Kopf zahlend): so greift beim Löschversuch des
        // Kopfes ausschließlich die Hauptnummer-Abhängigkeit, nicht zusätzlich die Zahler-Prüfung.
        $child = $this->validMember();
        $child['firstName'] = 'Kind';
        $child['birthDate'] = '2015-01-01';
        $child['familyRole'] = 'child';
        $child['primaryMemberNumber'] = $headMember['memberNumber'];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $child, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $childId = $this->string($this->responseData(), 'id');

        $this->client->request('DELETE', '/api/admin/v1/members/'.$headMemberId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Hauptnummer', $this->string($this->arrayData($this->responseData(), 'error'), 'message'));

        $this->client->request('DELETE', '/api/admin/v1/members/'.$childId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('DELETE', '/api/admin/v1/members/'.$headMemberId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(204);
    }

    public function testContributionRateCanBeUpdatedAndAffectsAnnualAmount(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $this->client->request('GET', '/api/admin/v1/contribution-rates', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $rates = $this->responseData();
        self::assertSame(8, $rates['total']);
        $items = $this->arrayList($rates, 'items');
        $juniorRate = null;
        foreach ($items as $item) {
            self::assertIsArray($item);
            if ($item['category'] === 'individual_junior') {
                $juniorRate = $item;
            }
        }
        self::assertIsArray($juniorRate);
        self::assertSame(3000, $juniorRate['amountCents']);
        self::assertSame(3000, $juniorRate['annualAmountCents']);
        $juniorRateId = $this->string($juniorRate, 'id');

        $this->client->jsonRequest('PUT', '/api/admin/v1/contribution-rates/'.$juniorRateId, [
            'label' => 'Einzelperson bis 18 Jahre',
            'amountCents' => 1500,
            'period' => 'half_yearly',
            'minAge' => null,
            'maxAge' => 18,
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $updated = $this->responseData();
        self::assertSame(1500, $updated['amountCents']);
        self::assertSame(3000, $updated['annualAmountCents']);
        self::assertSame(18, $updated['maxAge']);

        $this->client->jsonRequest('POST', '/api/admin/v1/contribution-rates', [
            'label' => 'Einmalige Beitrittsgebühr (Einzelperson)',
            'amountCents' => 1000,
            'period' => 'yearly',
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $custom = $this->responseData();
        self::assertNull($custom['category']);
        $customId = $this->string($custom, 'id');

        $this->client->request('DELETE', '/api/admin/v1/contribution-rates/'.$customId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(204);

        // Auch eine feste Grundkategorie kann gelöscht werden ...
        $this->client->request('DELETE', '/api/admin/v1/contribution-rates/'.$juniorRateId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/admin/v1/contribution-rates', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $afterDelete = $this->responseData();
        self::assertSame(7, $afterDelete['total']);

        // ... und über dieselbe Kategorie wieder neu angelegt werden.
        $this->client->jsonRequest('POST', '/api/admin/v1/contribution-rates', [
            'category' => 'individual_junior',
            'label' => 'Einzelperson bis 20 Jahre',
            'amountCents' => 3000,
            'period' => 'yearly',
            'maxAge' => 20,
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $recreated = $this->responseData();
        self::assertSame('individual_junior', $recreated['category']);

        $this->client->jsonRequest('POST', '/api/admin/v1/contribution-rates', [
            'category' => 'individual_junior',
            'label' => 'Doppelte Kategorie',
            'amountCents' => 3000,
            'period' => 'yearly',
            'maxAge' => 20,
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testMembersCanBeExportedAndImported(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        // Export liefert immer ein ZIP-Archiv (siehe `MemberExportZipArchive`) — ohne aktivierten
        // PIN-Schutz für `members.export` unverschlüsselt.
        $this->client->jsonRequest('POST', '/api/admin/v1/members/export', ['format' => 'json'], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('application/zip', (string) $this->client->getResponse()->headers->get('Content-Type'));
        $zipContent = $this->client->getResponse()->getContent();
        self::assertIsString($zipContent);
        $exported = json_decode($this->readZipEntry($zipContent, 'json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($exported);
        self::assertIsArray($exported['members']);
        self::assertCount(1, $exported['members']);

        $csv = "memberNumber;primaryMemberNumber;salutation;lastName;firstName;birthDate;street;postalCode;city;email;phone;familyRole;joinedAt;leftAt;function;accountHolder;iban;bankName;mandateReference;paymentMethod;paymentInterval;paymentDay;payerType;payerMemberId;nextBookingMonth;nextBookingYear\n"
            ."M-9001;M-9001;mr;Import;Ida;1980-05-01;Waldweg 1;14822;Borkheide;;;none;2026-01-01;;member;Ida Import;DE89370400440532013000;;M-9001;sepa_direct_debit;yearly;first;self_payer;;3;2027\n";
        // Das Dateiformat wird beim Import aus dem Namen des ZIP-Eintrags erkannt, nicht mehr
        // separat übermittelt (siehe `MemberExportZipArchive::extract`).
        $zipFile = $this->buildMemberZip($csv, 'csv');

        $this->client->request('POST', '/api/admin/v1/members/import', [], ['file' => new UploadedFile($zipFile, 'mitglieder.zip', 'application/zip', null, true)], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $importResult = $this->responseData();
        self::assertSame(1, $importResult['created']);
        self::assertSame(0, $importResult['updated']);
        self::assertSame([], $importResult['errors']);

        $this->client->request('POST', '/api/admin/v1/members/import', [], ['file' => new UploadedFile($zipFile, 'mitglieder.zip', 'application/zip', null, true)], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $secondImport = $this->responseData();
        self::assertSame(0, $secondImport['created']);
        self::assertSame(1, $secondImport['updated']);
    }

    /**
     * Ein vollständiger Export lässt sich in jedem Format 1:1 wiederherstellen: gleiche IDs,
     * Zahler-Verweise, Bemerkungen, Einmalgebühren, Beiträge, Zeitstempel und gelöschte Mitglieder.
     */
    public function testFullExportIsRestoredOneToOneInEveryFormat(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['familyRole' => 'head', 'lastName' => 'Müller & Söhne']), $headers);
        $headId = $this->string($this->responseData(), 'id');
        $headNumber = $this->string($this->responseData(), 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), [
            'firstName' => 'Kind', 'birthDate' => '2015-01-01', 'familyRole' => 'child', 'primaryMemberNumber' => $headNumber,
            'payerType' => 'other_member', 'payerMemberId' => $headId,
            'accountHolder' => null, 'iban' => null, 'bankName' => null, 'paymentMethod' => 'not_specified',
        ]), $headers);
        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$headId.'/remarks', ['text' => "Zeile 1; \"zitiert\"\nZeile 2 <b>&</b>"], $headers);
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['firstName' => 'Weg']), $headers);
        $deletedId = $this->string($this->responseData(), 'id');
        $this->client->jsonRequest('DELETE', '/api/admin/v1/members/'.$deletedId, [], $headers);
        self::assertResponseStatusCodeSame(204);

        $original = $this->exportedMembers($headers);
        self::assertCount(3, $original);
        self::assertNotNull($this->memberById($original, $deletedId)['deletedAt']);
        self::assertCount(1, $this->arrayList($this->memberById($original, $headId), 'remarks'));
        self::assertCount(1, $this->arrayList($this->memberById($original, $headId), 'oneTimeCharges'));

        foreach (['json', 'csv', 'xml'] as $format) {
            $this->client->jsonRequest('POST', '/api/admin/v1/members/export', ['format' => $format], $headers);
            $zipContent = $this->client->getResponse()->getContent();
            self::assertIsString($zipContent);
            $this->wipeMembers();

            $zipPath = $this->buildMemberZip($this->readZipEntry($zipContent, $format), $format);
            $this->client->request('POST', '/api/admin/v1/members/import', [], ['file' => new UploadedFile($zipPath, 'mitglieder.zip', 'application/zip', null, true)], $headers);
            self::assertResponseIsSuccessful();
            $result = $this->responseData();
            self::assertSame([], $result['errors'], $format);
            self::assertTrue($result['restored']);
            self::assertSame(3, $result['created'], $format);

            self::assertSame($this->withoutVersion($original), $this->withoutVersion($this->exportedMembers($headers)), $format);
        }

        // Erneuter Import überschreibt dieselben Datensätze, statt neue anzulegen.
        $this->client->jsonRequest('PUT', '/api/admin/v1/members/'.$headId, array_replace($this->memberById($original, $headId), ['version' => $this->int($this->memberById($this->exportedMembers($headers), $headId), 'version'), 'firstName' => 'Geändert']), $headers);
        self::assertResponseIsSuccessful();
        $this->client->jsonRequest('POST', '/api/admin/v1/members/export', ['format' => 'json'], $headers);
        $this->client->request('POST', '/api/admin/v1/members/import', [], ['file' => new UploadedFile($this->buildMemberZip((string) json_encode(['members' => $original]), 'json'), 'mitglieder.zip', 'application/zip', null, true)], $headers);
        self::assertSame(0, $this->responseData()['created']);
        self::assertSame(3, $this->responseData()['updated']);
        self::assertSame('Erika', $this->memberById($this->exportedMembers($headers), $headId)['firstName']);
    }

    public function testFullExportWithAnErrorRestoresNothing(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), $headers);
        $memberId = $this->string($this->responseData(), 'id');
        $original = $this->exportedMembers($headers);
        $broken = $original[0];
        self::assertIsArray($broken);
        $broken['firstName'] = 'Geändert';
        $second = array_replace($broken, ['id' => '99999999-9999-4999-8999-999999999999', 'payerType' => 'other_member', 'payerMemberId' => '88888888-8888-4888-8888-888888888888', 'memberNumber' => 'X-1']);

        $this->client->request('POST', '/api/admin/v1/members/import', [], ['file' => new UploadedFile($this->buildMemberZip((string) json_encode(['members' => [$broken, $second]]), 'json'), 'mitglieder.zip', 'application/zip', null, true)], $headers);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->responseData()['created']);
        self::assertSame(0, $this->responseData()['updated']);
        self::assertNotSame([], $this->responseData()['errors']);
        self::assertSame('Erika', $this->memberById($this->exportedMembers($headers), $memberId)['firstName']);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return list<mixed>
     */
    private function exportedMembers(array $headers): array
    {
        $this->client->jsonRequest('POST', '/api/admin/v1/members/export', ['format' => 'json'], $headers);
        self::assertResponseIsSuccessful();
        $zipContent = $this->client->getResponse()->getContent();
        self::assertIsString($zipContent);
        $decoded = json_decode($this->readZipEntry($zipContent, 'json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $this->arrayList($decoded, 'members');
    }

    /**
     * @param list<mixed> $members
     *
     * @return array<string, mixed>
     */
    private function memberById(array $members, string $id): array
    {
        foreach ($members as $member) {
            if (is_array($member) && ($member['id'] ?? null) === $id) {
                $result = [];
                foreach ($member as $key => $value) {
                    $result[(string) $key] = $value;
                }

                return $result;
            }
        }
        self::fail(sprintf('Mitglied %s fehlt im Export.', $id));
    }

    /**
     * Die Version ist ein technischer Zähler für das optimistische Sperren und zählt beim Schreiben hoch.
     *
     * @param list<mixed> $members
     *
     * @return list<mixed>
     */
    private function withoutVersion(array $members): array
    {
        return array_map(static function (mixed $member): mixed {
            if (is_array($member)) {
                unset($member['version']);
            }

            return $member;
        }, $members);
    }

    private function wipeMembers(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $connection = $entityManager->getConnection();
        $connection->executeStatement('DELETE FROM member_remark');
        $connection->executeStatement('DELETE FROM member_contribution_charge');
        $connection->executeStatement('DELETE FROM member');
        $entityManager->clear();
        $this->client->request('GET', '/api/admin/v1/members', server: []);
        self::assertSame([], $this->arrayList($this->responseData(), 'items'));
    }

    private function buildMemberZip(string $content, string $format): string
    {
        $path = tempnam(sys_get_temp_dir(), 'members-import-zip');
        self::assertIsString($path);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE) === true);
        $zip->addFromString("mitglieder.{$format}", $content);
        $zip->close();

        return $path;
    }

    private function readZipEntry(string $zipContent, string $format): string
    {
        $path = tempnam(sys_get_temp_dir(), 'members-export-zip');
        self::assertIsString($path);
        file_put_contents($path, $zipContent);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path) === true);
        $entry = $zip->getFromName("mitglieder.{$format}");
        $zip->close();
        self::assertIsString($entry);

        return $entry;
    }

    public function testSearchMatchesMultipleWordsAcrossDifferentFieldsRegardlessOfOrder(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $other = $this->validMember();
        $other['lastName'] = 'Beispiel';
        $other['firstName'] = 'Hans';
        $other['city'] = 'Potsdam';
        $other['email'] = 'hans@example.test';
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $other, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        // Nachname und Ort, in umgekehrter Reihenfolge zur Eingabe und über zwei verschiedene
        // Felder verteilt — eine reine Teilstring-Suche über einen einzelnen kombinierten Begriff
        // würde das nicht finden.
        $this->client->request('GET', '/api/admin/v1/members?search='.urlencode('Borkheide Musterfrau'), server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $result = $this->responseData();
        self::assertSame(1, $result['total']);
        $firstItem = $this->arrayList($result, 'items')[0];
        self::assertIsArray($firstItem);
        self::assertSame('Musterfrau', $firstItem['lastName']);

        $this->client->request('GET', '/api/admin/v1/members?search='.urlencode('Hans Beispiel'), server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->responseData()['total']);

        $this->client->request('GET', '/api/admin/v1/members?search='.urlencode('Musterfrau Potsdam'), server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->responseData()['total']);
    }

    public function testMembershipApplicationCanBeReleasedIntoMembersExactlyOnce(): void
    {
        $this->client->jsonRequest('POST', '/api/public/v1/membership-applications', [
            'membershipType' => 'individual',
            'applicants' => [[
                'salutation' => 'ms',
                'firstName' => 'Erika',
                'lastName' => 'Musterfrau',
                'birthDate' => '1990-06-15',
                'street' => 'Kirchanger',
                'houseNumber' => '14',
                'postalCode' => '14822',
                'city' => 'Borkheide',
                'phone' => '+49 123 456789',
                'email' => 'erika@example.test',
            ]],
            'accountHolder' => 'Erika Musterfrau',
            'iban' => 'DE89370400440532013000',
            'bankName' => 'Testbank',
            'signerName' => 'Erika Musterfrau',
            'termsAccepted' => true,
            'privacyAccepted' => true,
            'sepaAccepted' => true,
            'emailConsent' => true,
            'declarationVersion' => (new PageExtensionTexts(PageExtension::MembershipApplication))->consentVersion(),
        ]);
        self::assertResponseStatusCodeSame(202);
        $applicationId = $this->string($this->responseData(), 'id');

        $csrfToken = $this->loginAsSuperAdmin();
        $this->client->request('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/release', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $released = $this->responseData();
        self::assertNotNull($released['releasedAt']);
        $releasedMemberIds = $this->arrayList($released, 'releasedMemberIds');
        self::assertCount(1, $releasedMemberIds);
        $releasedMemberId = $releasedMemberIds[0];
        self::assertIsString($releasedMemberId);

        $this->client->request('GET', '/api/admin/v1/members/'.$releasedMemberId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $member = $this->responseData();
        self::assertSame('Musterfrau', $member['lastName']);
        // Die im Antrag erfasste Anrede wird übernommen, statt pauschal auf „Divers“ zu defaulten.
        self::assertSame('ms', $member['salutation']);
        self::assertSame('none', $member['familyRole']);
        self::assertSame('self_payer', $member['payerType']);
        $oneTimeCharges = $this->arrayList($member, 'oneTimeCharges');
        self::assertCount(1, $oneTimeCharges);
        $joiningFee = $oneTimeCharges[0];
        self::assertIsArray($joiningFee);
        self::assertSame('Beitrittsgebühr Einzelperson', $joiningFee['label']);

        $this->client->request('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/release', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * Füllt ein Mitglied erneut einen Antrag aus (neue Anschrift, neue Bankverbindung, ein Kind dazu),
     * zeigt die Antragsliste den Abgleich je Feld; die Übernahme aktualisiert das Mitglied und fügt
     * das Kind dem Haushalt hinzu, statt einen zweiten Haushalt anzulegen.
     */
    public function testApplicationOfAnExistingMemberCanBeMergedIntoTheirMembership(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $this->client->jsonRequest('POST', '/api/admin/v1/members', ['mandateReference' => 'BAD-ALT-1'] + $this->validMember(), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $existing = $this->responseData();
        $memberNumber = $this->string($existing, 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), [
            'salutation' => 'mr', 'firstName' => 'Max', 'birthDate' => '1988-02-02', 'familyRole' => 'partner', 'email' => null,
            'primaryMemberNumber' => $memberNumber, 'payerType' => 'other_member', 'payerMemberId' => $existing['id'],
            'accountHolder' => null, 'iban' => null,
        ]), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $partnerId = $this->string($this->responseData(), 'id');

        $this->client->jsonRequest('POST', '/api/public/v1/membership-applications', [
            'applicants' => [
                [
                    'salutation' => 'ms', 'firstName' => 'Erika', 'lastName' => 'Musterfrau', 'birthDate' => '1990-06-15',
                    'street' => 'Waldweg', 'houseNumber' => '3', 'postalCode' => '14822', 'city' => 'Borkheide',
                    'phone' => null, 'email' => 'erika@example.test',
                ],
                [
                    'salutation' => 'mr', 'firstName' => 'Paul', 'lastName' => 'Musterfrau', 'birthDate' => '2016-04-01',
                    'street' => 'Waldweg', 'houseNumber' => '3', 'postalCode' => '14822', 'city' => 'Borkheide',
                    'phone' => null, 'email' => null,
                ],
            ],
            'accountHolder' => 'Erika Musterfrau',
            'iban' => 'DE02 1203 0000 0000 2020 51',
            'bankName' => null,
            'signerName' => 'Erika Musterfrau',
            'termsAccepted' => true,
            'privacyAccepted' => true,
            'sepaAccepted' => true,
            'emailConsent' => false,
            'declarationVersion' => (new PageExtensionTexts(PageExtension::MembershipApplication))->consentVersion(),
        ]);
        self::assertResponseStatusCodeSame(202);
        $applicationId = $this->string($this->responseData(), 'id');

        $this->client->request('GET', '/api/admin/v1/membership-applications', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $application = $this->arrayList($this->responseData(), 'items')[0];
        self::assertIsArray($application);
        $match = $this->arrayData($application, 'memberMatch');
        self::assertSame($memberNumber, $match['primaryMemberNumber']);
        self::assertSame([], $match['conflictingMemberNumbers']);
        [$erika, $paul] = $this->arrayList($match, 'applicants');
        self::assertIsArray($erika);
        self::assertIsArray($paul);
        self::assertSame($memberNumber, $erika['memberNumber']);
        $statuses = array_column($this->arrayList($erika, 'fields'), 'status', 'key');
        self::assertSame('identical', $statuses['birthDate']);
        self::assertSame('identical', $statuses['lastName']);
        self::assertSame('changed', $statuses['street']);
        self::assertSame('kept', $statuses['phone']);
        self::assertNull($paul['memberId']);
        foreach ($this->arrayList($paul, 'fields') as $field) {
            self::assertIsArray($field);
            self::assertSame('new', $field['status']);
        }
        self::assertSame($memberNumber, $match['bankAccountMemberNumber']);
        $bankStatuses = array_column($this->arrayList($match, 'bankAccountFields'), 'status', 'key');
        self::assertSame(['accountHolder' => 'identical', 'iban' => 'changed', 'bankName' => 'kept'], $bankStatuses);
        $missing = $this->arrayList($match, 'missingMembers');
        self::assertCount(1, $missing);
        self::assertIsArray($missing[0]);
        self::assertSame($partnerId, $missing[0]['memberId']);
        self::assertNull($missing[0]['removalBlocker']);

        // Austritt nur für im Antrag fehlende Haushaltsmitglieder, nicht für gefundene Personen.
        $this->client->jsonRequest('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/merge', [
            'leave' => [$existing['id']],
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/merge', [
            'keep' => ['applicants' => ['0' => ['unknownField']], 'bank' => []],
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);

        // Für die Postleitzahl-/Ort-Felder gilt der Antrag, für die Straße bleibt der bisherige Wert.
        $this->client->jsonRequest('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/merge', [
            'keep' => ['applicants' => ['0' => ['street']], 'bank' => []],
            'leave' => [$partnerId],
        ], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertQueuedEmailCount(1);
        $confirmation = self::getMailerMessage();
        self::assertNotNull($confirmation);
        self::assertEmailAddressContains($confirmation, 'To', 'erika@example.test');
        self::assertEmailTextBodyContains($confirmation, 'Mitgliedsnummer '.$memberNumber);
        self::assertEmailTextBodyContains($confirmation, '- Erika Musterfrau (Hauptmitglied)');
        self::assertEmailTextBodyContains($confirmation, '- Paul Musterfrau (Kind)');
        self::assertEmailTextBodyNotContains($confirmation, 'Max Musterfrau');
        $merged = $this->responseData();
        self::assertSame($memberNumber, $merged['mergedIntoMemberNumber']);
        self::assertNotNull($merged['releasedAt']);
        $memberIds = $this->arrayList($merged, 'releasedMemberIds');
        self::assertCount(2, $memberIds);
        self::assertSame($existing['id'], $memberIds[0]);

        $this->client->request('GET', '/api/admin/v1/members/'.$this->string($existing, 'id'), server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        $updated = $this->responseData();
        self::assertSame('Kirchanger 14', $updated['street']);
        self::assertSame('DE02120300000000202051', $updated['iban']);
        self::assertSame('Testbank', $updated['bankName']);
        self::assertNull($updated['mandateReference']);
        self::assertSame('head', $updated['familyRole']);

        self::assertIsString($memberIds[1]);
        $this->client->request('GET', '/api/admin/v1/members/'.$memberIds[1], server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        $child = $this->responseData();
        self::assertSame('Paul', $child['firstName']);
        self::assertSame($memberNumber, $child['primaryMemberNumber']);
        self::assertSame('child', $child['familyRole']);
        self::assertSame('other_member', $child['payerType']);
        self::assertSame($existing['id'], $child['payerMemberId']);

        $this->client->request('GET', '/api/admin/v1/members/'.$partnerId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertSame((new \DateTimeImmutable('today'))->format('Y-m-d'), $this->responseData()['leftAt']);

        $this->client->request('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/merge', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testOnlyTheFamilyHeadIsChargedTheFamilyJoiningFee(): void
    {
        $this->client->jsonRequest('POST', '/api/public/v1/membership-applications', [
            'membershipType' => 'family',
            'applicants' => [
                [
                    'salutation' => 'ms', 'firstName' => 'Maria', 'lastName' => 'Muster', 'birthDate' => '1985-01-01',
                    'street' => 'Kirchanger', 'houseNumber' => '14', 'postalCode' => '14822', 'city' => 'Borkheide',
                    'phone' => null, 'email' => 'maria@example.test',
                ],
                [
                    'salutation' => 'mr', 'firstName' => 'Max', 'lastName' => 'Muster', 'birthDate' => '1983-01-01',
                    'street' => 'Kirchanger', 'houseNumber' => '14', 'postalCode' => '14822', 'city' => 'Borkheide',
                    'phone' => null, 'email' => null,
                ],
            ],
            'accountHolder' => 'Maria Muster',
            'iban' => 'DE89370400440532013000',
            'bankName' => 'Testbank',
            'signerName' => 'Maria Muster',
            'termsAccepted' => true,
            'privacyAccepted' => true,
            'sepaAccepted' => true,
            'emailConsent' => true,
            'declarationVersion' => (new PageExtensionTexts(PageExtension::MembershipApplication))->consentVersion(),
        ]);
        self::assertResponseStatusCodeSame(202);
        $applicationId = $this->string($this->responseData(), 'id');

        $csrfToken = $this->loginAsSuperAdmin();
        $this->client->request('POST', '/api/admin/v1/membership-applications/'.$applicationId.'/release', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $releasedMemberIds = $this->arrayList($this->responseData(), 'releasedMemberIds');
        self::assertCount(2, $releasedMemberIds);

        foreach ($releasedMemberIds as $index => $memberId) {
            self::assertIsString($memberId);
            $this->client->request('GET', '/api/admin/v1/members/'.$memberId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
            self::assertResponseIsSuccessful();
            $member = $this->responseData();
            $charges = $this->arrayList($member, 'oneTimeCharges');
            if ($index === 0) {
                self::assertSame('head', $member['familyRole']);
                self::assertCount(1, $charges);
                $charge = $charges[0];
                self::assertIsArray($charge);
                self::assertSame('Beitrittsgebühr Familie', $charge['label']);
                self::assertSame(2000, $charge['amountCents']);
            } else {
                self::assertSame('partner', $member['familyRole']);
                self::assertSame([], $charges);
            }
        }
    }

    public function testHouseholdAndPayerTotalAreAggregatedAcrossFamily(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        // Der Kopf wird zuerst angelegt, bekommt zu diesem Zeitpunkt mangels Kind im Haushalt noch
        // den normalen Einzelpersonen-Satz (siehe Moduldokumentation: die Berechnung erfolgt nur
        // beim jeweils bearbeiteten Datensatz, nicht rückwirkend für Geschwister).
        $head = array_replace($this->validMember(), [
            'lastName' => 'Familie', 'firstName' => 'Kopf', 'birthDate' => '1980-01-01', 'familyRole' => 'head',
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $head, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $headData = $this->responseData();
        $headId = $this->string($headData, 'id');
        $headNumber = $this->string($headData, 'memberNumber');
        self::assertSame(5000, $headData['contributionAmountCents']); // individual_senior, noch ohne Kind im Haushalt

        $child = array_replace($this->validMember(), [
            'lastName' => 'Familie', 'firstName' => 'Kind', 'birthDate' => '2016-01-01', 'familyRole' => 'child',
            'primaryMemberNumber' => $headNumber, 'payerType' => 'other_member', 'payerMemberId' => $headId,
            'accountHolder' => null, 'iban' => null, 'mandateReference' => null,
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $child, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $childData = $this->responseData();
        $childId = $this->string($childData, 'id');
        self::assertSame(4500, $this->int($childData, 'contributionAmountCents') + $this->int($childData, 'workAssignmentSurchargeCents')); // family_child_paying (3000) + Arbeitseinsatz (1500)

        // Jetzt existiert das Kind im Haushalt; eine Neuberechnung des Kopfs greift den Familienrabatt.
        $this->client->request('POST', '/api/admin/v1/members/'.$headId.'/recalculate-contribution', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $recalculatedHead = $this->responseData();
        self::assertSame(5500, $this->int($recalculatedHead, 'contributionAmountCents') + $this->int($recalculatedHead, 'workAssignmentSurchargeCents')); // family_adult (4000) + Arbeitseinsatz (1500)

        // Vom Kind aus abgefragt: Haushalt enthält beide, Zahler ist der Kopf, Summe über beide.
        $this->client->request('GET', '/api/admin/v1/members/'.$childId.'/household', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $household = $this->responseData();
        self::assertSame($headId, $this->string($this->arrayData($household, 'payer'), 'id'));
        self::assertCount(2, $this->arrayList($household, 'householdMembers'));
        // Das Beitragsjahr der Berechnung, damit die Oberfläche Beträge verschiedener Jahre unterscheidet.
        self::assertSame((int) date('Y'), $this->int($this->arrayData($household, 'payer'), 'contributionYear'));
        self::assertCount(2, $this->arrayList($household, 'payerEntries'));
        self::assertSame(10000, $this->int($household, 'payerTotalAnnualCents'));

        // Vom Kopf selbst aus abgefragt: identische Zahler-Summe (derselbe Selbstzahler).
        $this->client->request('GET', '/api/admin/v1/members/'.$headId.'/household', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame(10000, $this->int($this->responseData(), 'payerTotalAnnualCents'));

        // Zum Öffnen des Datensatzes: vollständiges Mitglied und Haushalt in einer Antwort.
        $this->client->request('GET', '/api/admin/v1/members/'.$childId.'/details', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $details = $this->responseData();
        $detailsMember = $this->arrayData($details, 'member');
        self::assertSame($childId, $this->string($detailsMember, 'id'));
        self::assertSame($this->string($childData, 'street'), $this->string($detailsMember, 'street'));
        $detailsHousehold = $this->arrayData($details, 'household');
        self::assertSame($headId, $this->string($this->arrayData($detailsHousehold, 'payer'), 'id'));
        self::assertCount(2, $this->arrayList($detailsHousehold, 'householdMembers'));
        self::assertSame(10000, $this->int($detailsHousehold, 'payerTotalAnnualCents'));
    }

    public function testRecalculatingOneHouseholdMemberRecalculatesTheWholeFamily(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $head = array_replace($this->validMember(), [
            'lastName' => 'Familie', 'firstName' => 'Kopf', 'birthDate' => '1980-01-01', 'familyRole' => 'head',
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $head, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $headData = $this->responseData();
        $headId = $this->string($headData, 'id');
        $headNumber = $this->string($headData, 'memberNumber');
        self::assertSame(5000, $this->int($headData, 'contributionAmountCents')); // individual_senior, noch ohne Kind im Haushalt

        $child = array_replace($this->validMember(), [
            'lastName' => 'Familie', 'firstName' => 'Kind', 'birthDate' => '2016-01-01', 'familyRole' => 'child',
            'primaryMemberNumber' => $headNumber, 'payerType' => 'other_member', 'payerMemberId' => $headId,
            'accountHolder' => null, 'iban' => null, 'mandateReference' => null,
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $child, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $childId = $this->string($this->responseData(), 'id');

        // Die Neuberechnung wird über das KIND ausgelöst, nicht über den Kopf. Trotzdem muss auch
        // der Kopf (ein anderes Mitglied desselben Haushalts) den Familienrabatt bekommen, da eine
        // Neuberechnung immer den gesamten Haushalt aktualisiert.
        $this->client->request('POST', '/api/admin/v1/members/'.$childId.'/recalculate-contribution', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame('family_child_paying', $this->responseData()['contributionCategory']);

        $this->client->request('GET', '/api/admin/v1/members/'.$headId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $reloadedHead = $this->responseData();
        self::assertSame('family_adult', $reloadedHead['contributionCategory']);
        self::assertSame(5500, $this->int($reloadedHead, 'contributionAmountCents') + $this->int($reloadedHead, 'workAssignmentSurchargeCents'));
    }

    public function testDashboardReportsMemberCountsAndTotalContribution(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        $second = array_replace($this->validMember(), ['lastName' => 'Zweite']);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $second, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        // Kündigung ist laut Beitrags- und Kassenordnung nur fristgemäß zum Jahresende möglich.
        $leavingAtYearEnd = array_replace($this->validMember(), [
            'lastName' => 'Kündigt', 'leftAt' => (new \DateTimeImmutable('today'))->format('Y').'-12-31',
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $leavingAtYearEnd, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        $leftLastYearEnd = array_replace($this->validMember(), [
            'lastName' => 'Ausgetreten', 'joinedAt' => '2020-01-01',
            'leftAt' => (new \DateTimeImmutable('today'))->modify('-1 year')->format('Y').'-12-31',
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $leftLastYearEnd, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        $this->client->request('GET', '/api/admin/v1/membership-dashboard', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $dashboard = $this->responseData();
        self::assertSame(4, $dashboard['totalMembers']);
        self::assertSame(0, $dashboard['pendingApplications']);
        self::assertSame(1, $dashboard['leavingAtYearEnd']);
        self::assertSame(1, $dashboard['leftLastYearEnd']);
        self::assertSame(1, $dashboard['inactive']);
        // Je beitragspflichtigem Mitglied: 5000 Beitrag (individual_senior) + 1500
        // Arbeitseinsatz-Zuschlag — das bereits letztes Jahr ausgetretene Mitglied ist laut
        // MemberContributionCalculator (hasLeft()) beitragsfrei und zählt hier mit 0 €.
        self::assertSame(19500, $dashboard['totalContributionCents']);
        self::assertSame(15000, $dashboard['membershipContributionCents']);
        self::assertSame(4500, $dashboard['workAssignmentSurchargeCents']);
        // Beim Anlegen berechnete Beitrittsgebühren (siehe `MemberOnboardingOrchestrator`), alle im laufenden Jahr.
        self::assertSame(4000, $dashboard['oneTimeChargeCents']);

        // Mitgliedschaften und Beitragssätze zählen nur die drei noch aktiven Mitglieder — jedes
        // mit eigener Hauptnummer, also drei Einzelmitgliedschaften.
        self::assertSame(4, $dashboard['payers']);
        self::assertSame(0, $dashboard['families']);
        self::assertSame(3, $dashboard['individualMemberships']);
        self::assertSame(3, $dashboard['adults']);
        self::assertSame(0, $dashboard['minors']);
        self::assertIsArray($dashboard['contributionRateCounts']);
        $countsByLabel = array_column($dashboard['contributionRateCounts'], 'count', 'label');
        self::assertSame(3, $countsByLabel['Einzelperson Erwachsen']);
        self::assertSame(0, $countsByLabel['Einzelperson Kind']);
        self::assertSame(3, $countsByLabel['Arbeitseinsatz']);
        self::assertArrayNotHasKey('Beitrittsgebühr Einzelperson', $countsByLabel);
    }

    public function testRecalculateAllUpdatesEveryMemberIncludingWholeHouseholds(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $standalone = array_replace($this->validMember(), ['lastName' => 'Einzelperson']);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $standalone, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $standaloneId = $this->string($this->responseData(), 'id');

        $head = array_replace($this->validMember(), [
            'lastName' => 'Familie', 'firstName' => 'Kopf', 'birthDate' => '1980-01-01', 'familyRole' => 'head',
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $head, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $headData = $this->responseData();
        $headId = $this->string($headData, 'id');
        $headNumber = $this->string($headData, 'memberNumber');
        self::assertSame(5000, $this->int($headData, 'contributionAmountCents')); // individual_senior, noch ohne Kind im Haushalt

        $child = array_replace($this->validMember(), [
            'lastName' => 'Familie', 'firstName' => 'Kind', 'birthDate' => '2016-01-01', 'familyRole' => 'child',
            'primaryMemberNumber' => $headNumber, 'payerType' => 'other_member', 'payerMemberId' => $headId,
            'accountHolder' => null, 'iban' => null, 'mandateReference' => null,
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $child, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);

        // Zum Zeitpunkt der Anlage des Kindes wurde nur dessen eigener (neuer) Datensatz berechnet
        // — der Familienrabatt des bereits vorher angelegten Kopfes wird erst durch die
        // Sammel-Neuberechnung nachgezogen.
        $this->client->request('GET', '/api/admin/v1/members/'.$headId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame('individual_senior', $this->responseData()['contributionCategory']);

        $this->client->request('POST', '/api/admin/v1/members/recalculate-contributions', server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $result = $this->responseData();
        self::assertSame(3, $result['updated']);
        self::assertSame([], $result['errors']);

        $this->client->request('GET', '/api/admin/v1/members/'.$headId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $reloadedHead = $this->responseData();
        self::assertSame('family_adult', $reloadedHead['contributionCategory']);

        $this->client->request('GET', '/api/admin/v1/members/'.$standaloneId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        self::assertSame('individual_senior', $this->responseData()['contributionCategory']);
    }

    public function testRecalculateAllUsesTheAgeReachedByTheEndOfTheGivenYear(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        // Zulässig sind nur das laufende und das folgende Beitragsjahr. Das Mitglied wird am 01.03.
        // des Folgejahres 21 — im laufenden Beitragsjahr also noch 20 (individual_junior), im
        // folgenden laut Stichtag 31.12. bereits 21 (individual_senior).
        $currentYear = (int) date('Y');
        $member = array_replace($this->validMember(), ['birthDate' => sprintf('%d-03-01', $currentYear - 20)]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $member, ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(201);
        $memberId = $this->string($this->responseData(), 'id');

        $this->client->jsonRequest('POST', '/api/admin/v1/members/recalculate-contributions', ['year' => (string) $currentYear], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertSame('individual_junior', $this->responseData()['contributionCategory']);
        self::assertSame(3000, $this->responseData()['contributionAmountCents']);

        $this->client->jsonRequest('POST', '/api/admin/v1/members/recalculate-contributions', ['year' => (string) ($currentYear + 1)], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId, server: ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertSame('individual_senior', $this->responseData()['contributionCategory']);
        self::assertSame(5000, $this->responseData()['contributionAmountCents']);
    }

    public function testRecalculateAllRejectsAnInvalidYear(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $this->client->jsonRequest('POST', '/api/admin/v1/members/recalculate-contributions', ['year' => 'not-a-year'], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testRecalculateAllRejectsAYearOutsideCurrentAndNext(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();

        $this->client->jsonRequest('POST', '/api/admin/v1/members/recalculate-contributions', ['year' => (string) ((int) date('Y') - 1)], ['HTTP_X_CSRF_TOKEN' => $csrfToken]);
        self::assertResponseStatusCodeSame(422);
    }

    /**
     * Beide Eltern ausgetreten, das Kind bleibt: „Zahler übertragen“ macht das Kind zum Zahler und
     * Hauptmitglied mit Bankverbindung, Mandat und Historie der Eltern. Danach lässt sich der
     * ausgetretene Elternteil löschen, ohne die Familie in einen ungültigen Zustand zu versetzen.
     */
    public function testPayerCanBeTransferredWithBankDataAndHistoryAndThenDeleted(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), [
            'familyRole' => 'head', 'mandateReference' => 'BAD-ALT-1', 'leftAt' => '2026-01-31',
        ]), $headers);
        self::assertResponseStatusCodeSame(201);
        $headId = $this->string($this->responseData(), 'id');
        $headNumber = $this->string($this->responseData(), 'memberNumber');

        $child = array_replace($this->validMember(), [
            'firstName' => 'Kind', 'birthDate' => '2014-01-01', 'familyRole' => 'child', 'primaryMemberNumber' => $headNumber,
            'payerType' => 'other_member', 'payerMemberId' => $headId,
            'accountHolder' => null, 'iban' => null, 'bankName' => null, 'paymentMethod' => 'not_specified',
        ]);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $child, $headers);
        self::assertResponseStatusCodeSame(201);
        $childId = $this->string($this->responseData(), 'id');
        $childNumber = $this->string($this->responseData(), 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($child, ['firstName' => 'Geschwister', 'birthDate' => '2016-01-01']), $headers);
        self::assertResponseStatusCodeSame(201);
        $siblingId = $this->string($this->responseData(), 'id');

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $exportedAt = new \DateTimeImmutable('2026-03-01 10:00:00');
        $entityManager->persist(new DirectDebitRecordEntity('dd-1', $headId, 'BAD-ALT-1', 2026, 'RCUR', $exportedAt, 7500, 'MSG-1', $exportedAt));
        $entityManager->persist(new WorkAssignmentRefundRecordEntity('wa-1', $headNumber, $headId, 2025, 1500, 'MSG-2', $exportedAt));
        $entityManager->flush();
        $entityManager->clear();

        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$headId.'/payer-transfer', [
            'successorMemberId' => $siblingId, 'keepSuccessorPaymentDetails' => true,
        ], $headers);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('keine eigenen Zahlungsdaten', $this->string($this->arrayData($this->responseData(), 'error'), 'message'));

        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$headId.'/payer-transfer', [
            'successorMemberId' => $childId, 'transferPrimaryMembership' => true,
        ], $headers);
        self::assertResponseIsSuccessful();
        $formerHead = $this->responseData();
        self::assertSame('other_member', $formerHead['payerType']);
        self::assertSame($childId, $formerHead['payerMemberId']);
        self::assertNull($formerHead['iban']);
        self::assertSame($childNumber, $formerHead['primaryMemberNumber']);

        $this->client->request('GET', '/api/admin/v1/members/'.$childId, server: $headers);
        $newPayer = $this->responseData();
        self::assertSame('self_payer', $newPayer['payerType']);
        self::assertSame('DE89370400440532013000', $newPayer['iban']);
        self::assertSame('Erika Musterfrau', $newPayer['accountHolder']);
        self::assertSame('BAD-ALT-1', $newPayer['mandateReference']);
        self::assertSame('head', $newPayer['familyRole']);
        self::assertSame($childNumber, $newPayer['primaryMemberNumber']);
        // Ohne erwachsenen, noch aktiven Elternteil kein Familien-Tarif mehr.
        self::assertSame('individual_junior', $newPayer['contributionCategory']);

        $this->client->request('GET', '/api/admin/v1/members/'.$siblingId, server: $headers);
        self::assertSame($childId, $this->responseData()['payerMemberId']);
        self::assertSame($childNumber, $this->responseData()['primaryMemberNumber']);

        // Auch die mitgeänderten Familienmitglieder tragen die auslösende Funktion.
        foreach ([$headId, $childId, $siblingId] as $affectedId) {
            $this->client->request('GET', '/api/admin/v1/members/'.$affectedId.'/history', server: $headers);
            $latest = $this->arrayList($this->responseData(), 'entries')[0];
            self::assertIsArray($latest);
            self::assertSame('transfer_payer', $latest['action']);
            self::assertSame('Membership Admin', $latest['actorDisplayName']);
        }

        $directDebitRecord = $entityManager->find(DirectDebitRecordEntity::class, 'dd-1');
        self::assertNotNull($directDebitRecord);
        self::assertSame($childId, $directDebitRecord->getPayerMemberId());
        $refundRecord = $entityManager->find(WorkAssignmentRefundRecordEntity::class, 'wa-1');
        self::assertNotNull($refundRecord);
        self::assertSame($childId, $refundRecord->getPayerMemberId());
        self::assertSame($childNumber, $refundRecord->getPrimaryMemberNumber());

        $this->client->request('DELETE', '/api/admin/v1/members/'.$headId, server: $headers);
        self::assertResponseStatusCodeSame(204);
        $this->client->request('GET', '/api/admin/v1/members/'.$siblingId, server: $headers);
        self::assertResponseIsSuccessful();
        self::assertSame($childId, $this->responseData()['payerMemberId']);
    }

    public function testPayerCanBeDeletedWhenASuccessorTakesOver(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), [
            'familyRole' => 'head', 'mandateReference' => 'BAD-ALT-2',
        ]), $headers);
        $headId = $this->string($this->responseData(), 'id');
        $headNumber = $this->string($this->responseData(), 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), [
            'firstName' => 'Partner', 'birthDate' => '1988-01-01', 'familyRole' => 'partner', 'primaryMemberNumber' => $headNumber,
            'payerType' => 'other_member', 'payerMemberId' => $headId, 'email' => null,
            'accountHolder' => null, 'iban' => null, 'bankName' => null, 'paymentMethod' => 'not_specified',
        ]), $headers);
        $partnerId = $this->string($this->responseData(), 'id');
        $partnerNumber = $this->string($this->responseData(), 'memberNumber');

        $this->client->jsonRequest('DELETE', '/api/admin/v1/members/'.$headId, ['successorMemberId' => $partnerId], $headers);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', '/api/admin/v1/members/'.$partnerId, server: $headers);
        $partner = $this->responseData();
        self::assertSame('self_payer', $partner['payerType']);
        self::assertSame('BAD-ALT-2', $partner['mandateReference']);
        self::assertSame('head', $partner['familyRole']);
        self::assertSame($partnerNumber, $partner['primaryMemberNumber']);
        self::assertNotNull($partner['contributionCategory']);
        // Die Kontaktdaten des Hauptmitglieds gehen an den Nachfolger.
        self::assertSame('erika@example.test', $partner['email']);
        $this->client->request('GET', '/api/admin/v1/members/'.$headId, server: $headers);
        self::assertResponseStatusCodeSame(404);

        // Soft-Delete: Der Datensatz bleibt erhalten, nur als gelöscht markiert.
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->clear();
        $deleted = $entityManager->find(MemberEntity::class, $headId);
        self::assertNotNull($deleted);
        self::assertNotNull($deleted->getDeletedAt());
        self::assertSame($headNumber, $deleted->getMemberNumber());
    }

    public function testWholeFamilyCanBeDeletedAtOnce(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['familyRole' => 'head']), $headers);
        $headId = $this->string($this->responseData(), 'id');
        $headNumber = $this->string($this->responseData(), 'memberNumber');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), [
            'firstName' => 'Kind', 'birthDate' => '2015-01-01', 'familyRole' => 'child', 'primaryMemberNumber' => $headNumber,
            'payerType' => 'other_member', 'payerMemberId' => $headId,
            'accountHolder' => null, 'iban' => null, 'bankName' => null, 'paymentMethod' => 'not_specified',
        ]), $headers);
        $childId = $this->string($this->responseData(), 'id');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['firstName' => 'Fremd']), $headers);
        $otherId = $this->string($this->responseData(), 'id');

        // Ein einzelnes Löschen des Hauptmitglieds verlangt einen Nachfolger, das Löschen der Familie nicht.
        $this->client->jsonRequest('DELETE', '/api/admin/v1/members/'.$childId.'/household', [], $headers);
        self::assertResponseIsSuccessful();
        self::assertSame(2, $this->int($this->responseData(), 'deletedCount'));

        foreach ([$headId, $childId] as $deletedId) {
            $this->client->request('GET', '/api/admin/v1/members/'.$deletedId, server: $headers);
            self::assertResponseStatusCodeSame(404);
        }
        $this->client->request('GET', '/api/admin/v1/members/'.$otherId, server: $headers);
        self::assertResponseIsSuccessful();
    }

    public function testDirectDebitPreviewAndExportForAPayer(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];

        $this->client->jsonRequest('PUT', '/api/admin/v1/direct-debit-creditor', [
            'name' => 'Waldbad Borkheide e.V.', 'creditorId' => 'DE97ZZZ09999999999', 'iban' => 'DE02120300000000202051', 'bic' => '',
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        // Neumitglied im laufenden Jahr (z. B. aus einem angenommenen Antrag).
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['joinedAt' => (new \DateTimeImmutable())->format('Y-m-d')]), $headers);
        self::assertResponseStatusCodeSame(201);
        $memberId = $this->string($this->responseData(), 'id');
        $memberNumber = $this->string($this->responseData(), 'memberNumber');
        $nextBookingYear = $this->int($this->responseData(), 'nextBookingYear');
        // Ein neuer SEPA-Selbstzahler bekommt sein erstes Mandat gleich bei der Anlage:
        // Referenz aus der Mitgliedsnummer, Datum = Eintrittsdatum.
        self::assertSame('WV-'.$memberNumber.'-00001', $this->responseData()['mandateReference']);
        self::assertSame((new \DateTimeImmutable())->format('Y-m-d'), $this->responseData()['mandateValidFrom']);

        // Ohne Gläubigerdaten bleibt nur dieser Hinderungsgrund.
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview', server: $headers);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->arrayList($this->responseData(), 'blockers'));

        // „Mandat erzeugen“ ist danach nicht mehr möglich.
        $this->client->request('POST', '/api/admin/v1/members/'.$memberId.'/mandate', server: $headers);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('PUT', '/api/admin/v1/direct-debit-creditor', [
            'name' => 'Waldbad Borkheide e.V.', 'creditorId' => 'DE98 ZZZ0 9999 9999 99', 'iban' => 'DE02 1203 0000 0000 2020 51', 'bic' => '',
        ], $headers);
        self::assertResponseIsSuccessful();
        self::assertTrue($this->responseData()['complete']);

        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview', server: $headers);
        self::assertResponseIsSuccessful();
        $preview = $this->responseData();
        self::assertSame([], $preview['blockers']);
        // Eintrittsjahr: Erstlastschrift für das laufende Jahr, noch keine Historie.
        self::assertTrue($preview['joiningYearDebit']);
        self::assertSame((int) date('Y'), $preview['contributionYear']);
        self::assertSame('FRST', $preview['defaultSequenceType']);
        self::assertNull($preview['lastDebit']);
        $positionIds = [];
        foreach ($this->arrayList($preview, 'positions') as $position) {
            self::assertIsArray($position);
            $positionIds[] = $this->string($position, 'id');
        }
        // Der Beitragsexport enthält nur den Beitrag; Pauschale und Beitrittsgebühr haben eigene Exporte.
        self::assertSame('contribution', $preview['kind']);
        self::assertSame([$memberId.':contribution'], $positionIds);

        $collectionDate = (new \DateTimeImmutable('+10 days'))->format('Y-m-d');
        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$memberId.'/direct-debit-export', [
            'collectionDate' => $collectionDate,
            'sequenceType' => 'FRST',
            'remittanceInformation' => 'Mitgliedsbeitrag 2026',
            'positionIds' => $positionIds,
        ], $headers);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<InstdAmt Ccy="EUR">50.00</InstdAmt>', $xml);
        self::assertStringContainsString('<ReqdColltnDt>'.$collectionDate.'</ReqdColltnDt>', $xml);
        self::assertStringContainsString('<IBAN>DE89370400440532013000</IBAN>', $xml);
        self::assertStringContainsString('<SeqTp>FRST</SeqTp>', $xml);

        // Danach: Folgelastschrift zur nächsten Buchung, die Erstlastschrift ist in der Historie.
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview', server: $headers);
        $afterFirst = $this->responseData();
        self::assertFalse($afterFirst['joiningYearDebit']);
        self::assertSame($nextBookingYear, $afterFirst['contributionYear']);
        self::assertSame('RCUR', $afterFirst['defaultSequenceType']);
        $lastDebit = $this->arrayData($afterFirst, 'lastDebit');
        self::assertSame('FRST', $lastDebit['sequenceType']);
        self::assertSame(5000, $lastDebit['amountCents']);
        // Die Lastschrift für das Eintrittsjahr lässt die nächste Buchung unverändert.
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId, server: $headers);
        self::assertSame($nextBookingYear, $this->responseData()['nextBookingYear']);

        // Arbeitseinsatz-Pauschale: eigener Export, Mandat ist bereits genutzt (RCUR).
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview?kind=work_assignment_surcharge', server: $headers);
        $surcharge = $this->responseData();
        self::assertSame('RCUR', $surcharge['defaultSequenceType']);
        self::assertNull($surcharge['lastDebit']);
        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$memberId.'/direct-debit-export', [
            'collectionDate' => $collectionDate,
            'sequenceType' => 'RCUR',
            'remittanceInformation' => 'Arbeitseinsatz-Pauschale',
            'positionIds' => [$memberId.':work_assignment_surcharge'],
            'kind' => 'work_assignment_surcharge',
        ], $headers);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('<InstdAmt Ccy="EUR">15.00</InstdAmt>', (string) $this->client->getResponse()->getContent());
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview?kind=work_assignment_surcharge', server: $headers);
        // Danach gilt die Pauschale für dieses Jahr als eingezogen.
        $warnings = $this->arrayList($this->responseData(), 'warnings');
        self::assertCount(1, $warnings);
        self::assertIsString($warnings[0]);
        self::assertStringContainsString('bereits', $warnings[0]);

        // Einmalgebühren: die Beitrittsgebühr wird nach dem Export nicht erneut angeboten.
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview?kind=one_time_charge', server: $headers);
        $chargePositions = $this->arrayList($this->responseData(), 'positions');
        self::assertCount(1, $chargePositions);
        self::assertIsArray($chargePositions[0]);
        $chargePositionId = $this->string($chargePositions[0], 'id');
        self::assertStringStartsWith($memberId.':charge:', $chargePositionId);
        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$memberId.'/direct-debit-export', [
            'collectionDate' => $collectionDate,
            'sequenceType' => 'RCUR',
            'remittanceInformation' => 'Beitrittsgebuehr',
            'positionIds' => [$chargePositionId],
            'kind' => 'one_time_charge',
        ], $headers);
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview?kind=one_time_charge', server: $headers);
        self::assertSame([], $this->arrayList($this->responseData(), 'positions'));

        $this->client->jsonRequest('POST', '/api/admin/v1/members/'.$memberId.'/direct-debit-export', [
            'collectionDate' => (new \DateTimeImmutable('yesterday'))->format('Y-m-d'),
            'sequenceType' => 'RCUR',
            'remittanceInformation' => 'Mitgliedsbeitrag 2026',
            'positionIds' => $positionIds,
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        // Zurücksetzen gibt es nur auf dem ddev-Testsystem.
        self::assertFalse($preview['resetAvailable']);
        $this->client->request('DELETE', '/api/admin/v1/members/'.$memberId.'/direct-debit-records', server: $headers);
        self::assertResponseStatusCodeSame(404);

        $_SERVER['IS_DDEV_PROJECT'] = 'true';
        try {
            $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview', server: $headers);
            self::assertTrue($this->responseData()['resetAvailable']);
            $this->client->request('DELETE', '/api/admin/v1/members/'.$memberId.'/direct-debit-records', server: $headers);
            self::assertResponseIsSuccessful();
            $result = $this->responseData();
            self::assertSame(3, $result['removedExports']);
            self::assertSame(0, $result['resetPayers'], 'Eintrittsjahr-Lastschrift: die nächste Buchung bleibt.');
        } finally {
            unset($_SERVER['IS_DDEV_PROJECT']);
        }

        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview', server: $headers);
        $reset = $this->responseData();
        self::assertNull($reset['lastDebit']);
        self::assertSame('FRST', $reset['defaultSequenceType']);
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId.'/direct-debit-preview?kind=one_time_charge', server: $headers);
        self::assertCount(1, $this->arrayList($this->responseData(), 'positions'), 'Die Beitrittsgebühr ist wieder offen.');
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId, server: $headers);
        self::assertSame($nextBookingYear, $this->responseData()['nextBookingYear']);
    }

    /**
     * Übersicht: ein Zahler ohne Mandat ist nicht exportierbar, einer mit Mandat schon. Der
     * Sammelexport enthält nur die exportierbaren Zahler, danach ist deren Eintrittsjahr in der
     * Historie und sie erscheinen als bereits eingezogen.
     */
    public function testDirectDebitOverviewAndBulkExport(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('PUT', '/api/admin/v1/direct-debit-creditor', [
            'name' => 'Waldbad Borkheide e.V.', 'creditorId' => 'DE98ZZZ09999999999', 'iban' => 'DE02120300000000202051', 'bic' => '',
        ], $headers);
        self::assertResponseIsSuccessful();

        $joinedAt = (new \DateTimeImmutable())->format('Y-m-d');
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['joinedAt' => $joinedAt]), $headers);
        $withMandateId = $this->string($this->responseData(), 'id');
        self::assertNotNull($this->responseData()['mandateReference']);
        $this->client->jsonRequest('POST', '/api/admin/v1/members', array_replace($this->validMember(), ['lastName' => 'Ohnemandat', 'joinedAt' => $joinedAt]), $headers);
        $created = $this->responseData();
        $withoutMandateId = $this->string($created, 'id');
        // Das automatisch erzeugte Mandat wieder entfernen, z. B. weil die Ermächtigung fehlt.
        $this->client->jsonRequest('PUT', '/api/admin/v1/members/'.$withoutMandateId, array_replace($this->validMember(), [
            'lastName' => 'Ohnemandat', 'joinedAt' => $joinedAt, 'memberNumber' => $created['memberNumber'], 'primaryMemberNumber' => $created['primaryMemberNumber'],
            'nextBookingMonth' => $created['nextBookingMonth'], 'nextBookingYear' => $created['nextBookingYear'], 'version' => $created['version'],
            'mandateReference' => null, 'mandateValidFrom' => null,
        ]), $headers);
        self::assertResponseIsSuccessful();
        self::assertNull($this->responseData()['mandateReference']);

        $this->client->request('GET', '/api/admin/v1/direct-debits', server: $headers);
        self::assertResponseIsSuccessful();
        $overview = $this->responseData();
        $invalid = $this->arrayList($overview, 'invalid');
        $valid = $this->arrayList($overview, 'valid');
        self::assertCount(1, $invalid);
        self::assertIsArray($invalid[0]);
        self::assertSame($withoutMandateId, $invalid[0]['payerId']);
        self::assertIsArray($invalid[0]['obstacles']);
        self::assertCount(1, $invalid[0]['obstacles']);
        self::assertIsArray($invalid[0]['obstacles'][0]);
        self::assertSame('missing_mandate', $invalid[0]['obstacles'][0]['kind']);
        self::assertSame([['kind' => 'missing_mandate', 'label' => 'Ohne Mandat', 'count' => 1]], $overview['obstacleCategories']);
        self::assertCount(1, $valid);
        self::assertIsArray($valid[0]);
        self::assertSame($withMandateId, $valid[0]['payerId']);
        self::assertSame('Musterfrau', $valid[0]['lastName']);
        self::assertSame(5000, $valid[0]['amountCents']);

        // Veraltete Auswahl wird abgelehnt.
        $this->client->jsonRequest('POST', '/api/admin/v1/direct-debits/export', ['payerIds' => [$withMandateId, $withoutMandateId]], $headers);
        self::assertResponseStatusCodeSame(422);

        $this->client->jsonRequest('POST', '/api/admin/v1/direct-debits/export', ['payerIds' => [$withMandateId]], $headers);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        $xml = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<NbOfTxs>1</NbOfTxs>', $xml);
        self::assertStringContainsString('<InstdAmt Ccy="EUR">50.00</InstdAmt>', $xml);
        self::assertStringContainsString('<SeqTp>FRST</SeqTp>', $xml);
        self::assertStringContainsString('sepa-lastschrift-sammel-beitraege-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));

        $this->client->request('GET', '/api/admin/v1/members/'.$withMandateId.'/direct-debit-preview', server: $headers);
        $lastDebit = $this->arrayData($this->responseData(), 'lastDebit');
        self::assertSame(5000, $lastDebit['amountCents']);

        // Pauschale und Einmalgebühren haben je eine eigene Übersicht und einen eigenen Sammelexport.
        foreach (['work_assignment_surcharge' => ['15.00', 'arbeitseinsatz'], 'one_time_charge' => ['10.00', 'einmalgebuehren']] as $kind => [$amount, $suffix]) {
            $this->client->request('GET', '/api/admin/v1/direct-debits?kind='.$kind, server: $headers);
            self::assertResponseIsSuccessful();
            $kindValid = $this->arrayList($this->responseData(), 'valid');
            self::assertCount(1, $kindValid, $kind);
            self::assertIsArray($kindValid[0]);
            self::assertSame($withMandateId, $kindValid[0]['payerId']);
            $this->client->jsonRequest('POST', '/api/admin/v1/direct-debits/export', ['payerIds' => [$withMandateId], 'kind' => $kind], $headers);
            self::assertResponseIsSuccessful();
            self::assertStringContainsString('<InstdAmt Ccy="EUR">'.$amount.'</InstdAmt>', (string) $this->client->getResponse()->getContent());
            self::assertStringContainsString('sepa-lastschrift-sammel-'.$suffix.'-', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
            $this->client->request('GET', '/api/admin/v1/direct-debits?kind='.$kind, server: $headers);
            self::assertSame([], $this->arrayList($this->responseData(), 'valid'), $kind);
        }

        $this->client->request('GET', '/api/admin/v1/direct-debits?kind=unknown', server: $headers);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * Gutschriften-Übersicht: ohne geleistete Stunden ist nichts zu überweisen, ein Export wird
     * abgelehnt; Beitragsjahre außerhalb der Auswahl ebenso.
     */
    public function testWorkAssignmentRefundOverviewAndExport(): void
    {
        $csrfToken = $this->loginAsSuperAdmin();
        $headers = ['HTTP_X_CSRF_TOKEN' => $csrfToken];
        $this->client->jsonRequest('POST', '/api/admin/v1/members', $this->validMember(), $headers);
        self::assertResponseIsSuccessful();
        $memberId = $this->string($this->responseData(), 'id');
        $currentYear = (int) (new \DateTimeImmutable())->format('Y');

        $this->client->request('GET', '/api/admin/v1/work-assignment-refunds', server: $headers);
        self::assertResponseIsSuccessful();
        $overview = $this->responseData();
        self::assertSame($currentYear, $overview['year']);
        self::assertSame([$currentYear, $currentYear - 1, $currentYear - 2], $overview['selectableYears']);
        self::assertSame([], $overview['valid']);
        self::assertSame([], $overview['invalid']);
        self::assertSame([], $overview['withoutAmount']);

        $this->client->jsonRequest('POST', '/api/admin/v1/work-assignment-refunds/export', [
            'year' => $currentYear,
            'executionDate' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d'),
            'primaryMemberNumbers' => [],
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        // Detailansicht eines Haushalts ohne Stunden: nichts zu überweisen.
        $this->client->request('GET', '/api/admin/v1/members/'.$memberId, server: $headers);
        $primaryMemberNumber = $this->string($this->responseData(), 'primaryMemberNumber');
        $this->client->request('GET', '/api/admin/v1/work-assignment-refunds/'.$primaryMemberNumber, server: $headers);
        self::assertResponseIsSuccessful();
        $detail = $this->responseData();
        self::assertSame($currentYear, $detail['year']);
        $entry = $this->arrayData($detail, 'entry');
        self::assertSame(0, $entry['amountCents']);
        self::assertSame('Musterfrau', $entry['lastName']);
        $members = $this->arrayList($detail, 'members');
        self::assertCount(1, $members);
        self::assertIsArray($members[0]);
        self::assertSame([], $members[0]['participations']);

        self::assertIsString($detail['defaultExecutionDate']);
        // Einzelexport ohne Betrag wird abgelehnt.
        $this->client->jsonRequest('POST', '/api/admin/v1/work-assignment-refunds/'.$primaryMemberNumber.'/export', [
            'year' => $currentYear,
            'executionDate' => $detail['defaultExecutionDate'],
        ], $headers);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/api/admin/v1/work-assignment-refunds/UNBEKANNT', server: $headers);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('GET', '/api/admin/v1/work-assignment-refunds?year=2000', server: $headers);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('GET', '/api/admin/v1/work-assignment-refunds?year=abc', server: $headers);
        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return array<string, mixed>
     */
    private function validMember(): array
    {
        return [
            'primaryMemberNumber' => null,
            'salutation' => 'ms',
            'lastName' => 'Musterfrau',
            'firstName' => 'Erika',
            'birthDate' => '1990-06-15',
            'street' => 'Kirchanger 14',
            'postalCode' => '14822',
            'city' => 'Borkheide',
            'email' => 'erika@example.test',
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
        ];
    }

    private function loginAsSuperAdmin(): string
    {
        $createUser = self::getContainer()->get(CreateUserUseCase::class);
        if (!$createUser instanceof CreateUserUseCase) {
            throw new \LogicException('Die Benutzeranlage ist im Testcontainer nicht verfügbar.');
        }
        $createUser->execute(new CreateUserRequest(
            email: 'membership-management-admin@example.test',
            displayName: 'Membership Admin',
            roles: [Role::SuperAdmin],
            moduleAccess: [
                new ModuleAccess(CmsModule::Members, ModuleRole::Editor),
                new ModuleAccess(CmsModule::ContributionRates, ModuleRole::Editor),
                new ModuleAccess(CmsModule::MembershipApplications, ModuleRole::Editor),
            ],
        ));
        $this->client->jsonRequest('POST', '/api/auth/v1/login-requests', ['email' => 'membership-management-admin@example.test']);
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
     */
    private function int(array $data, string $key): int
    {
        self::assertIsInt($data[$key]);

        return $data[$key];
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function arrayData(array $data, string $key): array
    {
        self::assertIsArray($data[$key]);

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
