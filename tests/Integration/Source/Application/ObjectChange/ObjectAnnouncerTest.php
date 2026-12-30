<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application\ObjectChange;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\ObjectTranslationPluginSpy;

final class ObjectAnnouncerTest extends AnnouncementTestCase
{
    /**
     * @return iterable<string, array{int, list<list<int>>}>
     */
    public static function parts(): iterable
    {
        yield 'as many as one announcement names' => [1000, [range(1, 1000)]];
        yield 'one more' => [1001, [range(1, 1000), [1001]]];
        yield 'as many as two name' => [
            2000,
            [range(1, 1000), range(1001, 2000)],
        ];
    }

    /**
     * @param list<list<int>> $parts the IDs that each announcement names
     */
    #[Test]
    #[DataProvider('parts')]
    public function announcesManyObjectsInParts(int $count, array $parts): void
    {
        $announcements = self::announcements();

        self::objectAnnouncer()
            ->announceObjects(ObjectType::Comment, range(1, $count));

        self::assertSame(
            array_map(
                static fn(array $ids): array
                    => ['comment', array_map(self::object(...), $ids)],
                $parts,
            ),
            $announcements->calls,
        );
    }

    /**
     * a post may have more comments than the memory holds argument sets
     */
    #[Test]
    public function announcesAPartBeforeItReadsTheNextOne(): void
    {
        $announcements = self::announcements();
        $announcedCount = null;
        $ids = (static function () use ($announcements, &$announcedCount): \Generator {
            yield from range(1, 1000);
            $announcedCount = count($announcements->calls);

            yield 1001;
        })();

        self::objectAnnouncer()->announceObjects(ObjectType::Comment, $ids);

        self::assertSame(1, $announcedCount);
    }

    /**
     * a tag that names one object of a translation group may show another
     */
    #[Test]
    public function announcesTheObjectsThatTranslateAChangedOneEachOnce(): void
    {
        $announcements = self::announcements();
        $plugin = new ObjectTranslationPluginSpy([
            [5 => 'en-US', 50 => 'de-DE', 500 => 'uk'],
        ]);

        self::objectAnnouncer($plugin)
            ->announceObjects(ObjectType::Post, [50, 7, 5]);

        self::assertSame(
            [['post', array_map(self::object(...), [50, 5, 500, 7])]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesObjectsThatTranslateEachOtherInOnePart(): void
    {
        $announcements = self::announcements();
        $plugin = new ObjectTranslationPluginSpy(array_map(
            static fn(int $id): array => [$id => 'en-US', $id + 500 => 'uk'],
            range(1, 500),
        ));

        self::objectAnnouncer($plugin)
            ->announceObjects(ObjectType::Post, range(1, 1000));

        self::assertCount(1, $announcements->calls);
    }

    #[Test]
    public function namesNoMoreObjectsAtOnceWhereEachHasATranslation(): void
    {
        $announcements = self::announcements();
        $plugin = new ObjectTranslationPluginSpy(array_map(
            static fn(int $id): array => [$id => 'en-US', $id + 5000 => 'uk'],
            range(1, 1000),
        ));

        self::objectAnnouncer($plugin)
            ->announceObjects(ObjectType::Post, range(1, 1000));

        self::assertSame([1000, 1000], array_map(
            static fn(array $call): int => count((array) $call[1]),
            $announcements->calls,
        ));
    }

    #[Test]
    public function announcesAMetaKeyOfTheObjectsThatTranslateItsObject(): void
    {
        $announcements = self::announcements();
        $plugin = new ObjectTranslationPluginSpy([
            [5 => 'en-US', 50 => 'de-DE'],
        ]);

        self::objectAnnouncer($plugin)->announceMeta(
            ObjectType::Post,
            [[5, 'price'], [7, 'size'], [5, 'color']],
        );

        self::assertSame(
            [['post', [
                ['id' => '5', 'meta' => 'price'],
                ['id' => '50', 'meta' => 'price'],
                ['id' => '7', 'meta' => 'size'],
                ['id' => '5', 'meta' => 'color'],
                ['id' => '50', 'meta' => 'color'],
            ]]],
            $announcements->calls,
        );
        self::assertSame([[ObjectType::Post, [5, 7]]], $plugin->calls);
    }

    /**
     * @return iterable<string, array{\Closure(ObjectAnnouncer): void}>
     */
    public static function announcementsOfTranslatedObjects(): iterable
    {
        yield 'objects' => [
            static fn(ObjectAnnouncer $objectAnnouncer) => $objectAnnouncer
                ->announceObjects(ObjectType::Post, range(1, 1001)),
        ];
        yield 'metas' => [
            static fn(ObjectAnnouncer $objectAnnouncer) => $objectAnnouncer
                ->announceMeta(ObjectType::Post, [[5, 'price']]),
        ];
    }

    /**
     * where a translation is not announced,
     * a cache keeps the former value of its tags
     *
     * @param \Closure(ObjectAnnouncer): void $announce
     */
    #[Test]
    #[DataProvider('announcementsOfTranslatedObjects')]
    public function announcesEveryObjectOnceWhereTheirTranslationsAreNotRead(
        \Closure $announce,
    ): void {
        $announcements = self::announcements();
        $reports = self::reportsOf('wp_trigger_error_run');
        $plugin = new ObjectTranslationPluginSpy();
        $plugin->failure = new ObjectReadException('the table is gone.');

        self::triggeredErrors(
            static fn() => $announce(self::objectAnnouncer($plugin)),
        );

        self::assertSame([['post', null]], $announcements->calls);
        self::assertCount(1, $reports->calls);
    }

    /**
     * a generator may read the IDs from the database as it gives them,
     * and its caller knows which other sources the failed read bears on
     */
    #[Test]
    public function leavesAFailedReadOfTheObjectsToItsCaller(): void
    {
        $exception = new ObjectReadException('the table is gone.');
        $ids = (static function () use ($exception): \Generator {
            yield 5;

            throw $exception;
        })();

        $this->expectExceptionObject($exception);

        self::objectAnnouncer()->announceObjects(ObjectType::Comment, $ids);
    }

    #[Test]
    public function reportsAFailedReadOnceAndAnnouncesEveryObjectEachTime(): void
    {
        $announcements = self::announcements();
        $reports = self::reportsOf('wp_trigger_error_run');
        $objectAnnouncer = self::objectAnnouncer();
        $exception = new ObjectReadException('the table is gone.');

        self::triggeredErrors(
            static function () use ($objectAnnouncer, $exception): void {
                $objectAnnouncer->announceUnreadObjects(
                    $exception,
                    ObjectType::Post,
                    ObjectType::User,
                );
                $objectAnnouncer
                    ->announceUnreadObjects($exception, ObjectType::Post);
            },
        );

        self::assertSame(
            [['post', null], ['user', null], ['post', null]],
            $announcements->calls,
        );
        self::assertCount(1, $reports->calls);
        self::assertIsString($reports->calls[0][1]);
        self::assertStringEndsWith(
            'which ones it reached: the table is gone.',
            $reports->calls[0][1],
        );
    }
}
