<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application\ObjectChange;

use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Integration\Source\Presentation\Hook\ChangeCallbacksTestCase;

/**
 * what is announced where a read of the database fails;
 * `SuspendedInvalidationCallbacksTest` has the changes whose reads succeed
 */
final class SuspendedChangeTrackerTest extends ChangeCallbacksTestCase
{
    #[Test]
    public function announcesEveryTermWhereTheReadOfTheTermsFails(): void
    {
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => self::withoutCleaning(
                static fn() => self::withBrokenQueries(
                    'term_taxonomy_id IN',
                    static fn() => self::suspendedChangeTracker()
                        ->announceTermsInTaxonomy([1]),
                ),
            ),
        );

        self::assertSame([['term', null]], $announcements->calls);
    }

    /**
     * the children are read before the deletion alone:
     * they have another parent after it
     */
    #[Test]
    public function announcesEveryPostWhereTheReadOfTheChildrenFailed(): void
    {
        $id = self::factory()->post->create(['post_type' => 'page']);
        $tracker = self::suspendedChangeTracker();
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => self::withoutCleaning(
                static function () use ($tracker, $id): void {
                    self::withBrokenQueries(
                        "post_parent = {$id}",
                        static fn() => $tracker->beginDeletion($id),
                    );
                    $tracker->endDeletion($id);
                },
            ),
        );

        self::assertSame([['post', null]], $announcements->calls);
    }

    #[Test]
    public function announcesEveryPostWhereTheReadOfThoseOfAnAuthorFailed(): void
    {
        $tracker = self::suspendedChangeTracker();
        $authorId = self::factory()->user->create();
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => self::withoutCleaning(
                static function () use ($tracker, $authorId): void {
                    self::withBrokenQueries(
                        "post_author = {$authorId}",
                        static fn() => $tracker->beginReassignment($authorId),
                    );
                    $tracker->endReassignment($authorId);
                },
            ),
        );

        self::assertSame([['post', null]], $announcements->calls);
    }

    /**
     * the cache of the user may be cleaned before the posts move,
     * so that the end of the reassignment is yet to come
     */
    #[Test]
    public function keepsThePostsOfAnAuthorWhereTheReadOfTheirMoveFails(): void
    {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $tracker = self::suspendedChangeTracker();
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => self::withoutCleaning(
                static function () use ($tracker, $authorId, $id): void {
                    $tracker->beginReassignment($authorId);
                    self::withBrokenQueries(
                        "post_author = {$authorId}",
                        static fn() => $tracker->endReassignment($authorId),
                    );
                    self::database()->update(
                        self::database()->posts,
                        ['post_author' => 0],
                        ['ID' => $id],
                    );
                    $tracker->endReassignment($authorId);
                },
            ),
        );

        self::assertSame(
            [['post', null], ['post', [self::object($id)]]],
            $announcements->calls,
        );
    }
}
