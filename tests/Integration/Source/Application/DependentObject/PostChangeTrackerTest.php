<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Application\DependentObject;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Source\Application\DependentObject\PostChangeTracker;
use Polunich\Zminna\Tests\Integration\Source\Presentation\Hook\ChangeCallbacksTestCase;

/**
 * what is announced where a read of the database fails;
 * `PostChangeCallbacksTest` has the changes whose reads succeed
 */
final class PostChangeTrackerTest extends ChangeCallbacksTestCase
{
    /**
     * the part of the SQL that reads the fields of a post
     */
    private const FIELDS_SQL = 'SELECT `post_author`, `post_parent`';

    /**
     * every object that may depend on a post:
     * its attachments, its comments and its author
     */
    private const EVERY_DEPENDENT = [
        ['post', null],
        ['comment', null],
        ['user', null],
    ];

    /**
     * the reads of one change each: a part of their SQL and the change
     *
     * @return iterable<string, array{
     *     string,
     *     \Closure(PostChangeTracker, int): void,
     * }>
     */
    public static function failingReads(): iterable
    {
        $changeStatus = static fn(PostChangeTracker $tracker, int $id) => $tracker
            ->changeStatus($id, 'publish', 'private');

        yield 'fields at a change of the status' => [
            self::FIELDS_SQL,
            $changeStatus,
        ];
        yield 'attachments' => ["post_type = 'attachment'", $changeStatus];
        yield 'comments' => ['comment_post_ID IN', $changeStatus];
        yield 'fields at a change of the type' => [
            self::FIELDS_SQL,
            static fn(PostChangeTracker $tracker, int $id) => $tracker
                ->changeType($id),
        ];
        yield 'attachments to clean' => [
            "post_type = 'attachment'",
            static fn(PostChangeTracker $tracker, int $id) => $tracker
                ->refreshAttachments($id),
        ];
    }

    /**
     * @param \Closure(PostChangeTracker, int): void $change
     */
    #[Test]
    #[DataProvider('failingReads')]
    public function announcesEveryDependentWhereAReadFails(
        string $sql,
        \Closure $change,
    ): void {
        $id = self::factory()->post->create();
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => self::withBrokenQueries(
                $sql,
                static fn() => $change(self::postChangeTracker(), $id),
            ),
        );

        self::assertSame(self::EVERY_DEPENDENT, $announcements->calls);
    }

    /**
     * the dependents are read before the deletion alone:
     * nothing leads from the deleted post to them after it
     */
    #[Test]
    public function announcesEveryDependentOnceAPostIsDeletedWhoseReadFailed(): void
    {
        $id = self::factory()->post->create();
        $tracker = self::postChangeTracker();
        $announcements = self::announcements();
        self::withBrokenQueries(
            'comment_post_ID IN',
            static fn() => $tracker->beginDeletion($id, self::fields($id)),
        );
        self::assertSame([], $announcements->calls);

        self::triggeredErrors(static fn() => $tracker->endDeletion($id));

        self::assertSame(self::EVERY_DEPENDENT, $announcements->calls);
    }

    /**
     * WordPress takes the fields before the update from its cache,
     * which may be out of date during an import:
     * they may equal those that the update writes, and hide the change
     */
    #[Test]
    public function announcesEveryDependentAfterAnUpdateWhoseStartWasNotRead(): void
    {
        $id = self::factory()->post->create();
        $tracker = self::postChangeTracker();
        self::triggeredErrors(
            static fn() => self::withBrokenQueries(
                self::FIELDS_SQL,
                static fn() => $tracker->beginUpdate($id),
            ),
        );
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => $tracker->endUpdate($id, self::fields($id)),
        );

        self::assertSame(self::EVERY_DEPENDENT, $announcements->calls);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function updatesWithAFailedRead(): iterable
    {
        yield 'at the start of the update' => [self::FIELDS_SQL, 'no query'];
        yield 'at the change of the status' => ['no query', self::FIELDS_SQL];
    }

    /**
     * @param string $startSql a part of the SQL that fails at the start
     * @param string $changeSql a part of the SQL that fails at the change
     */
    #[Test]
    #[DataProvider('updatesWithAFailedRead')]
    public function announcesEveryDependentOnceForAStatusThatAnUpdateChanges(
        string $startSql,
        string $changeSql,
    ): void {
        $id = self::factory()->post->create();
        $tracker = self::postChangeTracker();
        self::triggeredErrors(
            static fn() => self::withBrokenQueries(
                $startSql,
                static fn() => $tracker->beginUpdate($id),
            ),
        );
        $announcements = self::announcements();

        self::triggeredErrors(
            static fn() => self::withBrokenQueries(
                $changeSql,
                static fn() => $tracker
                    ->changeStatus($id, 'draft', 'publish'),
            ),
        );

        self::assertSame(self::EVERY_DEPENDENT, $announcements->calls);
    }

    /**
     * @return array<mixed>
     */
    private static function fields(int $id): array
    {
        $post = get_post($id);
        self::assertInstanceOf(\WP_Post::class, $post);

        return get_object_vars($post);
    }
}
