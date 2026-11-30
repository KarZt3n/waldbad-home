<?php

namespace App\Tests\Unit\Logic\Event\Schedule\Model;

use App\Logic\Common\Exception\BusinessRuleViolationException;
use App\Logic\Event\Schedule\Model\EventSchedule;
use App\Logic\Event\Schedule\Model\EventScheduleActivity;
use App\Logic\Event\Schedule\Model\EventScheduleCallToAction;
use App\Logic\Event\Schedule\Model\EventScheduleImage;
use App\Logic\Event\Schedule\Model\EventScheduleKind;
use PHPUnit\Framework\TestCase;

final class EventScheduleTest extends TestCase
{
    public function testValidWorkAssignmentIsAccepted(): void
    {
        $now = new \DateTimeImmutable('2026-08-28T10:00:00+00:00');
        $schedule = new EventSchedule(
            id: 'schedule-1',
            kind: EventScheduleKind::WorkAssignment,
            title: 'Frühjahrsputz',
            date: '2026-04-18',
            time: '09:00',
            content: '<p>Wir machen das Waldbad startklar.</p>',
            mediaUrl: null,
            mediaAlt: null,
            mediaSource: null,
            layout: null,
            imageWidthPercent: null,
            verticalAlignment: null,
            textAlignment: null,
            imageFit: null,
            helpEnabled: true,
            helpButtonLabel: 'Ich möchte helfen!',
            visible: true,
            activities: [
                new EventScheduleActivity(
                    id: 'activity-assignment-1',
                    position: 0,
                    activityId: 'activity-1',
                    requiredHelpers: 5, selectable: true,
                    time: '09:30',
                    meetTime: '09:15',
                    meetPlace: 'Haupteingang',
                    remark: 'Bitte Handschuhe mitbringen.',
                ),
            ],
            callToActions: [
                new EventScheduleCallToAction(id: 'cta-1', position: 0, label: 'Mehr erfahren', url: '/verein', pageId: null),
            ], images: [],
            createdAt: $now,
            updatedAt: $now,
        );

        self::assertSame(EventScheduleKind::WorkAssignment, $schedule->kind);
        self::assertCount(1, $schedule->activities);
        self::assertSame('09:15', $schedule->activities[0]->meetTime);
    }

    public function testTitleIsRequired(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('Überschrift');

        $now = new \DateTimeImmutable();
        new EventSchedule(
            id: 'schedule-2', kind: EventScheduleKind::Event, title: '   ', date: '2026-04-18', time: '09:00',
            content: '', mediaUrl: null, mediaAlt: null, mediaSource: null, layout: null, imageWidthPercent: null,
            verticalAlignment: null, textAlignment: null, imageFit: null, helpEnabled: false, helpButtonLabel: null,
            visible: true, activities: [], callToActions: [], images: [], createdAt: $now, updatedAt: $now,
        );
    }

    public function testDateMustBeValid(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('Datum');

        $now = new \DateTimeImmutable();
        new EventSchedule(
            id: 'schedule-3', kind: EventScheduleKind::Event, title: 'Sommerfest', date: '2026-13-40', time: '09:00',
            content: '', mediaUrl: null, mediaAlt: null, mediaSource: null, layout: null, imageWidthPercent: null,
            verticalAlignment: null, textAlignment: null, imageFit: null, helpEnabled: false, helpButtonLabel: null,
            visible: true, activities: [], callToActions: [], images: [], createdAt: $now, updatedAt: $now,
        );
    }

    public function testDuplicateActivityAssignmentIsRejected(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('nur einmal zugeordnet');

        $now = new \DateTimeImmutable();
        new EventSchedule(
            id: 'schedule-4', kind: EventScheduleKind::WorkAssignment, title: 'Arbeitseinsatz', date: '2026-04-18',
            time: '09:00', content: '', mediaUrl: null, mediaAlt: null, mediaSource: null, layout: null,
            imageWidthPercent: null, verticalAlignment: null, textAlignment: null, imageFit: null, helpEnabled: true,
            helpButtonLabel: null, visible: true,
            activities: [
                new EventScheduleActivity(id: 'a1', position: 0, activityId: 'activity-1', requiredHelpers: 2, selectable: true),
                new EventScheduleActivity(id: 'a2', position: 1, activityId: 'activity-1', requiredHelpers: 3, selectable: true),
            ],
            callToActions: [], images: [], createdAt: $now, updatedAt: $now,
        );
    }

    public function testActivityMeetTimeMustBeValidFormat(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('Treffzeit');

        new EventScheduleActivity(id: 'a1', position: 0, activityId: 'activity-1', requiredHelpers: 2, selectable: true, meetTime: '9:5');
    }

    public function testActivityRequiredHelpersMustBePositive(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('zwischen 1 und 999');

        new EventScheduleActivity(id: 'a1', position: 0, activityId: 'activity-1', requiredHelpers: 0, selectable: true);
    }

    public function testActivityIsListedOnlyWithoutRequiredHelpersByDefault(): void
    {
        $activity = new EventScheduleActivity(id: 'a1', position: 0, activityId: 'activity-1', requiredHelpers: null);

        self::assertFalse($activity->selectable);
        self::assertNull($activity->requiredHelpers);
    }

    public function testSelectableActivityRequiresRequiredHelpers(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('auswählbare Aktivität');

        new EventScheduleActivity(id: 'a1', position: 0, activityId: 'activity-1', requiredHelpers: null, selectable: true);
    }

    public function testListedActivityMustNotHaveRequiredHelpers(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('keine benötigte Helferzahl');

        new EventScheduleActivity(id: 'a1', position: 0, activityId: 'activity-1', requiredHelpers: 3);
    }

    public function testReviseKeepsIdentityAndKind(): void
    {
        $now = new \DateTimeImmutable('2026-08-28T10:00:00+00:00');
        $schedule = new EventSchedule(
            id: 'schedule-5', kind: EventScheduleKind::Event, title: 'Sommerfest', date: '2026-06-01', time: '15:00',
            content: '', mediaUrl: null, mediaAlt: null, mediaSource: null, layout: null, imageWidthPercent: null,
            verticalAlignment: null, textAlignment: null, imageFit: null, helpEnabled: false, helpButtonLabel: null,
            visible: true, activities: [], callToActions: [], images: [], createdAt: $now, updatedAt: $now,
        );

        $later = $now->modify('+1 day');
        $revised = $schedule->revise(
            title: 'Sommerfest (verschoben)', date: '2026-06-08', time: '16:00', content: '<p>Neuer Termin</p>',
            mediaUrl: null, mediaAlt: null, mediaSource: null, layout: null, imageWidthPercent: null,
            verticalAlignment: null, textAlignment: null, imageFit: null, helpEnabled: false, helpButtonLabel: null,
            visible: true, activities: [], callToActions: [], images: [], updatedAt: $later,
        );

        self::assertSame('schedule-5', $revised->id);
        self::assertSame(EventScheduleKind::Event, $revised->kind);
        self::assertSame('2026-06-08', $revised->date);
        self::assertSame($now, $revised->createdAt);
        self::assertSame($later, $revised->updatedAt);
    }

    public function testAdditionalImagesRequireMainImage(): void
    {
        $this->expectException(BusinessRuleViolationException::class);
        $this->expectExceptionMessage('Hauptbild');

        $this->scheduleWithImages(null, [new EventScheduleImage(id: 'i1', position: 0, url: '/uploads/a.jpg', alt: null)]);
    }

    public function testNumberOfAdditionalImagesIsLimited(): void
    {
        $images = [];
        for ($position = 0; $position <= EventSchedule::MAX_IMAGES; ++$position) {
            $images[] = new EventScheduleImage(id: 'i'.$position, position: $position, url: '/uploads/'.$position.'.jpg', alt: null);
        }

        $this->expectException(BusinessRuleViolationException::class);

        $this->scheduleWithImages('/uploads/main.jpg', $images);
    }

    public function testReplacingAdditionalImageKeepsOrderAndIdentity(): void
    {
        $schedule = $this->scheduleWithImages('/uploads/main.jpg', [
            new EventScheduleImage(id: 'i1', position: 0, url: '/uploads/a.jpg', alt: 'A'),
            new EventScheduleImage(id: 'i2', position: 1, url: '/uploads/b.jpg', alt: 'B'),
        ]);

        self::assertTrue($schedule->referencesMedia('/uploads/b.jpg'));
        self::assertFalse($schedule->referencesMedia('/uploads/c.jpg'));

        $replaced = $schedule->withMediaReplaced('/uploads/a.jpg', '/uploads/c.jpg', new \DateTimeImmutable('2026-08-29T10:00:00+00:00'));

        self::assertSame('/uploads/main.jpg', $replaced->mediaUrl);
        self::assertSame(['/uploads/c.jpg', '/uploads/b.jpg'], array_map(static fn (EventScheduleImage $image): string => $image->url, $replaced->images));
        self::assertSame('i1', $replaced->images[0]->id);
        self::assertSame('A', $replaced->images[0]->alt);
    }

    public function testRemovingMainImagePromotesFirstAdditionalImage(): void
    {
        $schedule = $this->scheduleWithImages('/uploads/main.jpg', [
            new EventScheduleImage(id: 'i1', position: 0, url: '/uploads/a.jpg', alt: 'A'),
            new EventScheduleImage(id: 'i2', position: 1, url: '/uploads/b.jpg', alt: null),
        ]);

        $replaced = $schedule->withMediaReplaced('/uploads/main.jpg', null, new \DateTimeImmutable('2026-08-29T10:00:00+00:00'));

        self::assertSame('/uploads/a.jpg', $replaced->mediaUrl);
        self::assertSame('A', $replaced->mediaAlt);
        self::assertNull($replaced->mediaSource);
        self::assertCount(1, $replaced->images);
        self::assertSame('/uploads/b.jpg', $replaced->images[0]->url);
        self::assertSame(0, $replaced->images[0]->position);
    }

    public function testRemovingAdditionalImageRenumbersPositions(): void
    {
        $schedule = $this->scheduleWithImages('/uploads/main.jpg', [
            new EventScheduleImage(id: 'i1', position: 0, url: '/uploads/a.jpg', alt: null),
            new EventScheduleImage(id: 'i2', position: 1, url: '/uploads/b.jpg', alt: null),
        ]);

        $replaced = $schedule->withMediaReplaced('/uploads/a.jpg', null, new \DateTimeImmutable('2026-08-29T10:00:00+00:00'));

        self::assertSame('/uploads/main.jpg', $replaced->mediaUrl);
        self::assertSame('Quelle', $replaced->mediaSource);
        self::assertCount(1, $replaced->images);
        self::assertSame('i2', $replaced->images[0]->id);
        self::assertSame(0, $replaced->images[0]->position);
    }

    /** @param list<EventScheduleImage> $images */
    private function scheduleWithImages(?string $mediaUrl, array $images): EventSchedule
    {
        $now = new \DateTimeImmutable('2026-08-28T10:00:00+00:00');

        return new EventSchedule(
            id: 'schedule-images', kind: EventScheduleKind::Event, title: 'Sommerfest', date: '2026-06-01', time: '15:00',
            content: '', mediaUrl: $mediaUrl, mediaAlt: $mediaUrl === null ? null : 'Hauptbild', mediaSource: $mediaUrl === null ? null : 'Quelle',
            layout: null, imageWidthPercent: null, verticalAlignment: null, textAlignment: null, imageFit: null,
            helpEnabled: false, helpButtonLabel: null, visible: true, activities: [], callToActions: [], images: $images,
            createdAt: $now, updatedAt: $now,
        );
    }
}
