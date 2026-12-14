<?php

namespace App\Tests\Integration\Data\Event\Template;

use App\Data\Event\Template\Processor\DoctrineEventTemplateProcessor;
use App\Logic\Event\Schedule\Model\EventScheduleKind;
use App\Logic\Event\Template\Model\EventTemplate;
use App\Logic\Event\Template\Model\EventTemplateActivity;
use App\Logic\Event\Template\Model\EventTemplateCallToAction;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineEventTemplateProcessorTest extends KernelTestCase
{
    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('Der EntityManager ist im Testcontainer nicht verfügbar.');
        }
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    /** Die Mediathek speichert Vorlagen beim Ersetzen eines Bildes mit unveränderten Kennungen erneut. */
    public function testReplacingTheImageKeepsActivitiesAndButtons(): void
    {
        $processor = self::getContainer()->get(DoctrineEventTemplateProcessor::class);
        if (!$processor instanceof DoctrineEventTemplateProcessor) {
            throw new \LogicException('Der Processor ist im Testcontainer nicht verfügbar.');
        }
        $now = new \DateTimeImmutable('2026-12-01T10:00:00');
        $template = new EventTemplate(
            id: 'template-1',
            kind: EventScheduleKind::Event,
            title: 'Weihnachtsmarkt',
            content: '<p>Glühwein am Teich.</p>',
            mediaUrl: '/uploads/media/wmarkt.jpeg',
            mediaAlt: null,
            mediaSource: null,
            layout: null,
            imageWidthPercent: null,
            verticalAlignment: null,
            textAlignment: null,
            imageFit: null,
            helpEnabled: true,
            helpButtonLabel: null,
            activities: [new EventTemplateActivity('template-activity-1', 0, 'activity-a', 3, selectable: true)],
            callToActions: [new EventTemplateCallToAction('template-cta-1', 0, 'Programm', 'https://example.test/programm', null)],
            createdAt: $now,
            updatedAt: $now,
        );
        $processor->save($template);

        $saved = $processor->save($template->withMediaUrl('/uploads/media/wmarkt.webp', new \DateTimeImmutable('2026-12-14T13:00:00')));

        self::assertSame('/uploads/media/wmarkt.webp', $saved->mediaUrl);
        self::assertSame(['template-activity-1'], array_map(static fn (EventTemplateActivity $activity): string => $activity->id, $saved->activities));
        self::assertSame(['template-cta-1'], array_map(static fn (EventTemplateCallToAction $action): string => $action->id, $saved->callToActions));
    }
}
