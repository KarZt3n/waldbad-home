<?php

namespace App\Tests\Integration\Data\Event\Schedule;

use App\Data\Event\Schedule\Processor\DoctrineEventScheduleProcessor;
use App\Logic\Event\Schedule\Model\EventSchedule;
use App\Logic\Event\Schedule\Model\EventScheduleActivity;
use App\Logic\Event\Schedule\Model\EventScheduleCallToAction;
use App\Logic\Event\Schedule\Model\EventScheduleImage;
use App\Logic\Event\Schedule\Model\EventScheduleKind;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineEventScheduleProcessorTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::bootKernel();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        if (!$entityManager instanceof EntityManagerInterface) {
            throw new \LogicException('Der EntityManager ist im Testcontainer nicht verfügbar.');
        }
        $this->entityManager = $entityManager;
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
    }

    /**
     * Die Mediathek stellt Bildverweise um und speichert dabei Aktivitäten und Buttons mit ihren
     * bisherigen Kennungen erneut; das führte zu einer Kollision in der Identity Map.
     */
    public function testSavingAgainKeepsChildEntriesWithTheirIdentifiers(): void
    {
        $processor = $this->processor();
        $schedule = $this->schedule();
        $processor->save($schedule);

        $saved = $processor->save($schedule->withMediaReplaced(
            '/uploads/media/wmarkt.jpeg',
            '/uploads/media/wmarkt.webp',
            new \DateTimeImmutable('2026-12-14T13:00:00'),
        ));

        self::assertSame('/uploads/media/wmarkt.webp', $saved->mediaUrl);
        self::assertSame('/uploads/media/wmarkt.webp', $saved->images[0]->url);
        self::assertSame(['activity-entry-1', 'activity-entry-2'], array_map(static fn (EventScheduleActivity $activity): string => $activity->id, $saved->activities));
        self::assertSame(['cta-1'], array_map(static fn (EventScheduleCallToAction $action): string => $action->id, $saved->callToActions));

        $this->entityManager->clear();
        $reloaded = $processor->save($saved->revise(
            title: $saved->title,
            date: $saved->date,
            time: $saved->time,
            content: $saved->content,
            mediaUrl: $saved->mediaUrl,
            mediaAlt: $saved->mediaAlt,
            mediaSource: $saved->mediaSource,
            layout: $saved->layout,
            imageWidthPercent: $saved->imageWidthPercent,
            verticalAlignment: $saved->verticalAlignment,
            textAlignment: $saved->textAlignment,
            imageFit: $saved->imageFit,
            helpEnabled: $saved->helpEnabled,
            helpButtonLabel: $saved->helpButtonLabel,
            visible: $saved->visible,
            activities: [new EventScheduleActivity('activity-entry-2', 0, 'activity-b', 2, '15:00', selectable: true)],
            callToActions: [],
            images: $saved->images,
            updatedAt: new \DateTimeImmutable('2026-12-14T14:00:00'),
        ));

        self::assertCount(1, $reloaded->activities);
        self::assertSame('15:00', $reloaded->activities[0]->time);
        self::assertSame(0, $reloaded->activities[0]->position);
        self::assertSame([], $reloaded->callToActions);
    }

    private function schedule(): EventSchedule
    {
        $now = new \DateTimeImmutable('2026-12-01T10:00:00');

        return new EventSchedule(
            id: 'schedule-1',
            kind: EventScheduleKind::Event,
            title: 'Weihnachtsmarkt',
            date: '2026-12-19',
            time: '14:00',
            content: '<p>Glühwein am Teich.</p>',
            mediaUrl: '/uploads/media/wmarkt.jpeg',
            mediaAlt: 'Weihnachtsmarkt',
            mediaSource: null,
            layout: null,
            imageWidthPercent: null,
            verticalAlignment: null,
            textAlignment: null,
            imageFit: null,
            helpEnabled: true,
            helpButtonLabel: null,
            visible: true,
            activities: [
                new EventScheduleActivity('activity-entry-1', 0, 'activity-a', 3, selectable: true),
                new EventScheduleActivity('activity-entry-2', 1, 'activity-b', 2, selectable: true),
            ],
            callToActions: [new EventScheduleCallToAction('cta-1', 0, 'Programm', 'https://example.test/programm', null)],
            images: [new EventScheduleImage('image-1', 0, '/uploads/media/wmarkt.jpeg', null)],
            createdAt: $now,
            updatedAt: $now,
        );
    }

    private function processor(): DoctrineEventScheduleProcessor
    {
        $processor = self::getContainer()->get(DoctrineEventScheduleProcessor::class);
        if (!$processor instanceof DoctrineEventScheduleProcessor) {
            throw new \LogicException('Der Processor ist im Testcontainer nicht verfügbar.');
        }

        return $processor;
    }
}
