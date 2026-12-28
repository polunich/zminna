<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Presentation\Hook\PostTypeChangeCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;

final class PostTypeChangeCallbacksTest extends AnnouncementTestCase
{
    /**
     * WordPress writes the type through SQL.
     * where its cache does not hold the post,
     * it reads the post only after that
     *
     * @return iterable<string, array{bool}>
     */
    public static function statesOfTheCache(): iterable
    {
        yield 'the post in the cache' => [true];
        yield 'the post out of the cache' => [false];
    }

    #[Test]
    #[DataProvider('statesOfTheCache')]
    public function announcesWhatDependsOnAPostThatTakesAnotherType(
        bool $isCached,
    ): void {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $commentId = self::approvedComment($id);
        $announcements = self::listen();

        if ($isCached) {
            get_post($id);
        } else {
            wp_cache_delete((string) $id, 'posts');
        }

        set_post_type($id, 'page');

        self::assertSame(
            [
                ['comment', [self::object($commentId)]],
                ['user', [self::object($authorId)]],
            ],
            $announcements->calls,
        );
    }

    /**
     * the cleaning of the cache of the post ends its change of type,
     * so the cleaning of another post belongs to none
     */
    #[Test]
    public function announcesNothingForThePostCleanedAfterAChangeOfType(
    ): void {
        $id = self::factory()->post->create();
        $otherId = self::factory()->post->create([
            'post_author' => self::factory()->user->create(),
        ]);
        self::approvedComment($otherId);
        self::listen();
        set_post_type($id, 'page');
        $announcements = self::announcements();

        clean_post_cache($otherId);

        self::assertSame([], $announcements->calls);
    }

    private static function listen(): ActionSpy
    {
        (new PostTypeChangeCallbacks(self::postChangeTracker()))->addHooks();

        return self::announcements();
    }
}
