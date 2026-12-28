<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application\ObjectChange;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Source\Application\ObjectChange\TranslationChangeTracker;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;

final class TranslationChangeTrackerTest extends AnnouncementTestCase
{
    /**
     * 5 translated 50 and translates 60 after the change:
     * a tag that names any of the three may show another object
     */
    #[Test]
    public function announcesTheObjectsOfTheGroupsBeforeAndAfterTheChange(): void
    {
        $announcements = self::announcements();
        $tracker = self::tracker();

        $tracker->onTranslationsChanging(self::change([5, 50]));
        self::assertSame([], $announcements->calls);
        $tracker->onTranslationsChanged(self::change([5, 60]));

        self::assertEqualsCanonicalizing(
            [['post', array_map(self::object(...), [5, 50, 60])]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesTheObjectsOfAChangeThatComesUntold(): void
    {
        $announcements = self::announcements();

        self::tracker()->onTranslationsChanged(self::change([5, 50]));

        self::assertEqualsCanonicalizing(
            [['post', array_map(self::object(...), [5, 50])]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesTheFormerObjectsOfAChangeOnce(): void
    {
        $announcements = self::announcements();
        $tracker = self::tracker();
        $tracker->onTranslationsChanging(self::change([5, 50]));
        $tracker->onTranslationsChanged(self::change([5]));
        $announcements->calls = [];

        $tracker->onTranslationsChanged(self::change([5]));

        self::assertSame(
            [['post', [self::object(5)]]],
            $announcements->calls,
        );
    }

    /**
     * a term and a post may have one ID, and so may the posts of two sites
     */
    #[Test]
    public function keepsTheFormerObjectsOfEachTypeSiteAndKeyApart(): void
    {
        $announcements = self::announcements();
        $sites = new SitesStub();
        $tracker = self::tracker($sites);
        $tracker->onTranslationsChanging(self::change([5, 50]));

        $tracker->onTranslationsChanged(self::change([5], ObjectType::Term));
        $tracker->onTranslationsChanged(self::change([7], key: '7'));
        $sites->currentId = 2;
        $tracker->onTranslationsChanged(self::change([5]));

        self::assertSame(
            [
                ['term', [self::object(5)]],
                ['post', [self::object(7)]],
                ['post', [self::object(5)]],
            ],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesEveryObjectOfAChangeThatNamesNone(): void
    {
        $announcements = self::announcements();
        $tracker = self::tracker();
        $change = TranslationChange::ofAnyObject(ObjectType::Term);

        $tracker->onTranslationsChanging($change);
        $tracker->onTranslationsChanged($change);

        self::assertSame([['term', null]], $announcements->calls);
    }

    /**
     * @return iterable<string, array{TranslationChange, TranslationChange}>
     */
    public static function unreadChanges(): iterable
    {
        yield 'former objects' => [self::unreadChange(), self::change([5])];
        yield 'latter objects' => [self::change([5]), self::unreadChange()];
    }

    /**
     * where an object is not announced,
     * a cache keeps the former value of its tags
     */
    #[Test]
    #[DataProvider('unreadChanges')]
    public function announcesEveryObjectWhereTheDatabaseFails(
        TranslationChange $former,
        TranslationChange $latter,
    ): void {
        $announcements = self::announcements();
        $reports = self::reportsOf('wp_trigger_error_run');
        $tracker = self::tracker();

        self::triggeredErrors(
            static function () use ($tracker, $former, $latter): void {
                $tracker->onTranslationsChanging($former);
                $tracker->onTranslationsChanged($latter);
            },
        );

        self::assertSame([['post', null]], $announcements->calls);
        self::assertCount(1, $reports->calls);
        self::assertIsString($reports->calls[0][1]);
        self::assertStringEndsWith('the table is gone.', $reports->calls[0][1]);
    }

    /**
     * @param list<int> $ids
     */
    private static function change(
        array $ids,
        ObjectType $type = ObjectType::Post,
        string $key = '5',
    ): TranslationChange {
        return new TranslationChange($type, $key, static fn(): array => $ids);
    }

    private static function unreadChange(): TranslationChange
    {
        return new TranslationChange(
            ObjectType::Post,
            '5',
            static fn(): never
                => throw new ObjectReadException('the table is gone.'),
        );
    }

    private static function tracker(
        SitesStub $sites = new SitesStub(),
    ): TranslationChangeTracker {
        return new TranslationChangeTracker(self::objectAnnouncer(), $sites);
    }
}
