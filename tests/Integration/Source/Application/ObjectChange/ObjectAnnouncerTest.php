<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application\ObjectChange;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectReadException;
use Polunich\Zminna\Source\Domain\Object\ObjectType;
use Polunich\Zminna\Tests\Integration\Source\Presentation\Hook\ChangeCallbacksTestCase;

final class ObjectAnnouncerTest extends ChangeCallbacksTestCase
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
