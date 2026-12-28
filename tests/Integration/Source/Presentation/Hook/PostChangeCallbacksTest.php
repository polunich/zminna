<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressCacheCleaning;
use Polunich\Zminna\Source\Presentation\Hook\PostChangeCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;

final class PostChangeCallbacksTest extends AnnouncementTestCase
{
    /**
     * while a visitor sees a post,
     * the visitor sees its approved comments, its author and its attachments
     */
    #[Test]
    public function announcesWhatDependsOnAPostWhoseStatusChanges(): void
    {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $commentId = self::factory()->comment->create([
            'comment_post_ID' => $id,
            'comment_approved' => '1',
        ]);
        self::factory()->comment->create([
            'comment_post_ID' => $id,
            'comment_approved' => '0',
        ]);
        $attachmentId = self::factory()->attachment->create([
            'post_parent' => $id,
            'post_mime_type' => 'image/jpeg',
        ]);
        $announcements = self::listen();

        wp_update_post(['ID' => $id, 'post_status' => 'private']);

        self::assertContains(
            ['comment', [self::object($commentId)]],
            $announcements->calls,
        );
        self::assertContains(
            ['user', [self::object($authorId)]],
            $announcements->calls,
        );
        self::assertContains(
            ['post', [self::object($attachmentId)]],
            $announcements->calls,
        );
    }

    /**
     * WordPress cleans no cache while an import suspends the cleaning,
     * and reads the post after an update as it was before it
     *
     * @return iterable<string, array{\Closure(\Closure(): mixed): mixed}>
     */
    public static function statesOfTheCleaning(): iterable
    {
        yield 'the caches cleaned' => [
            static fn(\Closure $change): mixed => $change(),
        ];
        yield 'no cache cleaned' => [self::withoutCleaning(...)];
    }

    /**
     * the filters of an update get the fields with slashes,
     * which would make the quote in the password look like a change
     *
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesNothingForAPostWhoseVisibilityStays(
        \Closure $make,
    ): void {
        $id = self::factory()->post->create([
            'post_author' => self::factory()->user->create(),
            'post_password' => "it's",
        ]);
        self::approvedComment($id);
        $announcements = self::listen();

        $make(static fn() => wp_update_post(
            ['ID' => $id, 'post_title' => 'another title'],
        ));
        clean_post_cache($id);

        self::assertSame([], $announcements->calls);
    }

    /**
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesWhatDependsOnAPostWhosePasswordChanges(
        \Closure $make,
    ): void {
        $id = self::factory()->post->create();
        $commentId = self::factory()->comment->create([
            'comment_post_ID' => $id,
            'comment_approved' => '1',
        ]);
        $announcements = self::listen();

        $make(static fn() => wp_update_post(
            ['ID' => $id, 'post_password' => 'secret'],
        ));

        self::assertContains(
            ['comment', [self::object($commentId)]],
            $announcements->calls,
        );
    }

    /**
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesTheFormerAndTheNewAuthorOfAPost(
        \Closure $make,
    ): void {
        $formerId = self::factory()->user->create();
        $newId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();

        $make(static fn() => wp_update_post(
            ['ID' => $id, 'post_author' => $newId],
        ));

        self::assertContains(
            ['user', [self::object($formerId), self::object($newId)]],
            $announcements->calls,
        );
    }

    /**
     * a callback of the update may write the post through SQL
     */
    #[Test]
    public function announcesTheAuthorThatACallbackOfAnUpdateWrites(): void
    {
        $formerId = self::factory()->user->create();
        $newId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();
        add_action('edit_post', static function (int $id) use ($newId): void {
            self::database()->update(
                self::database()->posts,
                ['post_author' => $newId],
                ['ID' => $id],
            );
            clean_post_cache($id);
        });

        wp_update_post(['ID' => $id, 'post_title' => 'another title']);

        self::assertContains(
            ['user', [self::object($formerId), self::object($newId)]],
            $announcements->calls,
        );
    }

    /**
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesTheFormerAuthorOfAPostWithdrawnAtOnce(
        \Closure $make,
    ): void {
        $formerId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();

        $make(static fn() => wp_update_post([
            'ID' => $id,
            'post_author' => self::factory()->user->create(),
            'post_status' => 'draft',
        ]));

        self::assertContains(
            ['user', [self::object($formerId)]],
            $announcements->calls,
        );
    }

    /**
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesWhatDependsOnAPostThatAnUpdateGivesAnotherType(
        \Closure $make,
    ): void {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $commentId = self::approvedComment($id);
        $announcements = self::listen();

        $make(static fn() => wp_update_post(
            ['ID' => $id, 'post_type' => 'revision'],
        ));

        self::assertSame(
            [
                ['comment', [self::object($commentId)]],
                ['user', [self::object($authorId)]],
            ],
            $announcements->calls,
        );
    }

    /**
     * the hooks of an update around the write, and the priority of a callback
     * that updates the same post again, under each state of the cleaning
     *
     * @return iterable<string, array{
     *     \Closure(\Closure(): mixed): mixed,
     *     string,
     *     int,
     * }>
     */
    public static function callbacksThatUpdateAgain(): iterable
    {
        $moments = [
            'before the write' => ['pre_post_update', 10],
            'right before the write' => ['pre_post_update', PHP_INT_MAX],
            'after the write' => ['edit_post', 10],
        ];

        foreach (self::statesOfTheCleaning() as $state => [$make]) {
            foreach ($moments as $moment => [$hook, $priority]) {
                yield "{$state}, {$moment}" => [$make, $hook, $priority];
            }
        }
    }

    /**
     * each author has the post between two of the updates,
     * and a page may show the author until an announcement after that
     *
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('callbacksThatUpdateAgain')]
    public function announcesEveryAuthorThatNestedUpdatesGiveAPost(
        \Closure $make,
        string $hook,
        int $priority,
    ): void {
        [$formerId, $secondId, $outerId, $innerId] = self::factory()->user
            ->create_many(4);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();

        $make(static function () use (
            $id,
            $secondId,
            $outerId,
            $innerId,
            $hook,
            $priority,
        ): void {
            wp_update_post(['ID' => $id, 'post_author' => $secondId]);
            $updateAgain = static function () use (
                $id,
                $innerId,
                $hook,
                $priority,
                &$updateAgain,
            ): void {
                self::assertIsCallable($updateAgain);
                remove_action($hook, $updateAgain, $priority);
                wp_update_post(['ID' => $id, 'post_author' => $innerId]);
            };
            add_action($hook, $updateAgain, $priority);
            wp_update_post(['ID' => $id, 'post_author' => $outerId]);
        });

        $isInnerLast = $hook === 'edit_post';
        $authorIds = [
            $formerId,
            $secondId,
            $isInnerLast ? $outerId : $innerId,
            $isInnerLast ? $innerId : $outerId,
        ];
        $changes = array_filter(
            $announcements->calls,
            static fn(array $call): bool => $call[0] === 'user',
        );
        self::assertSame(
            [
                ['user', [
                    self::object($authorIds[0]),
                    self::object($authorIds[1]),
                ]],
                ['user', [
                    self::object($authorIds[1]),
                    self::object($authorIds[2]),
                ]],
                ['user', [
                    self::object($authorIds[2]),
                    self::object($authorIds[3]),
                ]],
            ],
            array_values($changes),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function statusesOfANestedUpdate(): iterable
    {
        yield 'published in between' => ['draft', 'publish', 'draft'];
        yield 'withdrawn in between' => ['publish', 'draft', 'publish'];
        yield 'published in between, then private' => [
            'draft',
            'publish',
            'private',
        ];
    }

    /**
     * WordPress names as the former status of the outer update
     * the one that the post had before the nested update
     */
    #[Test]
    #[DataProvider('statusesOfANestedUpdate')]
    public function announcesTheStatusThatAnUpdateWritesOverANestedOne(
        string $former,
        string $nested,
        string $last,
    ): void {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create([
            'post_author' => $authorId,
            'post_status' => $former,
        ]);
        $commentId = self::approvedComment($id);
        $announcements = self::listen();
        $statuses = [];
        add_action(
            'zminna_values_changed',
            static function (string $source) use ($id, &$statuses): void {
                $statuses[$source] = get_post_status($id);
            },
        );
        $update = static function () use ($id, $nested, &$update): void {
            self::assertIsCallable($update);
            remove_action('pre_post_update', $update);
            wp_update_post(['ID' => $id, 'post_status' => $nested]);
        };
        add_action('pre_post_update', $update);

        wp_update_post(['ID' => $id, 'post_status' => $last]);

        self::assertSame($last, get_post_status($id));
        self::assertSame($last, $statuses['user'] ?? null);
        self::assertSame($last, $statuses['comment'] ?? null);
        self::assertSame(
            [(string) $commentId, (string) $commentId],
            self::idsOf('comment', $announcements),
        );
    }

    /**
     * a callback of the insertion may update the post
     * before WordPress names its first status
     */
    #[Test]
    public function announcesTheAuthorOfANewPostThatACallbackUpdates(): void
    {
        $authorId = self::factory()->user->create();
        $announcements = self::listen();
        $update = static function (int $id) use (&$update): void {
            self::assertIsCallable($update);
            remove_action('clean_post_cache', $update);
            wp_update_post(['ID' => $id, 'post_title' => 'another title']);
        };
        add_action('clean_post_cache', $update);

        self::factory()->post->create(['post_author' => $authorId]);

        self::assertSame(
            [['user', [self::object($authorId)]]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesAChangeOfTheStatusAndTheAuthorOnce(): void
    {
        [$formerId, $newId] = self::factory()->user->create_many(2);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $commentId = self::approvedComment($id);
        $announcements = self::listen();

        wp_update_post([
            'ID' => $id,
            'post_author' => $newId,
            'post_status' => 'private',
        ]);

        self::assertEqualsCanonicalizing(
            [
                ['comment', [self::object($commentId)]],
                ['user', [self::object($formerId)]],
            ],
            $announcements->calls,
        );
    }

    /**
     * a plugin may copy a post to another site of the network as it changes
     */
    #[Test]
    public function keepsAPostApartFromThatOfAnotherSiteWithItsId(): void
    {
        self::skipWithoutNetwork();
        [$formerId, $secondId, $thirdId, $otherId] = self::factory()->user
            ->create_many(4);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $siteId = self::factory()->blog->create();
        switch_to_blog($siteId);
        self::factory()->post->create(
            ['import_id' => $id, 'post_author' => $otherId],
        );
        restore_current_blog();
        $announcements = self::listen();

        self::withoutCleaning(static function () use (
            $id,
            $siteId,
            $secondId,
            $thirdId,
        ): void {
            wp_update_post(['ID' => $id, 'post_author' => $secondId]);
            switch_to_blog($siteId);
            wp_update_post(['ID' => $id, 'post_title' => 'another title']);
            restore_current_blog();
            wp_update_post(['ID' => $id, 'post_author' => $thirdId]);
        });

        self::assertSame(
            [
                ['user', [self::object($formerId), self::object($secondId)]],
                ['user', [self::object($secondId), self::object($thirdId)]],
            ],
            $announcements->calls,
        );
    }

    /**
     * a plugin that copies posts across a network
     * deletes the copy of a post with the post
     */
    #[Test]
    public function keepsADeletedPostApartFromThatOfAnotherSiteWithItsId(
    ): void {
        self::skipWithoutNetwork();
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $attachmentId = self::attachment($id);
        $siteId = self::factory()->blog->create();
        switch_to_blog($siteId);
        self::factory()->post->create(
            ['import_id' => $id, 'post_status' => 'draft'],
        );
        restore_current_blog();
        $announcements = self::listen();
        $isCopyDeleted = false;
        add_action(
            'delete_post',
            static function () use ($id, $siteId, &$isCopyDeleted): void {
                if ($isCopyDeleted) {
                    return;
                }

                $isCopyDeleted = true;
                switch_to_blog($siteId);
                wp_delete_post($id, true);
                restore_current_blog();
            },
        );

        wp_delete_post($id, true);

        self::assertContains(
            ['post', [self::object($attachmentId)]],
            $announcements->calls,
        );
        self::assertContains(
            ['user', [self::object($authorId)]],
            $announcements->calls,
        );
    }

    /**
     * a callback of the deletion of an attachment cleans the cache
     * of the post that has its ID on another site
     */
    #[Test]
    public function keepsADeletedAttachmentApartFromAPostOfAnotherSite(): void
    {
        self::skipWithoutNetwork();
        $deletedId = self::attachment(self::factory()->post->create());
        $innerId = self::attachment($deletedId);
        $siteId = self::factory()->blog->create();
        switch_to_blog($siteId);
        self::factory()->post->create(['import_id' => $deletedId]);
        restore_current_blog();
        self::listen();
        $sites = [];
        add_action(
            'zminna_values_changed',
            static function (
                string $source,
                ?array $argumentSets,
            ) use ($innerId, &$sites): void {
                if (
                    self::arguments($argumentSets)
                        === [self::object($innerId)]
                ) {
                    $sites[] = get_current_blog_id();
                }
            },
            10,
            2,
        );
        add_action(
            'deleted_post',
            static function () use ($deletedId, $siteId): void {
                switch_to_blog($siteId);
                clean_post_cache($deletedId);
                restore_current_blog();
            },
            20,
        );

        wp_delete_attachment($deletedId, true);

        self::assertSame([get_current_blog_id()], array_unique($sites));
    }

    /**
     * the fields of a post are kept for the length of its update:
     * what a plugin writes through SQL afterwards
     * is no change of the next update
     */
    #[Test]
    public function announcesNoChangeThatWasWrittenBetweenTwoUpdates(): void
    {
        [$formerId, $newId] = self::factory()->user->create_many(2);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();
        wp_update_post(['ID' => $id, 'post_title' => 'second title']);
        self::database()->update(
            self::database()->posts,
            ['post_author' => $newId],
            ['ID' => $id],
        );
        clean_post_cache($id);
        $announcements->calls = [];

        wp_update_post(['ID' => $id, 'post_title' => 'third title']);

        self::assertSame([], $announcements->calls);
    }

    /**
     * an update that failed leaves the fields of its post and its count,
     * and a post of another author takes the ID after the deletion:
     * its insertion announces its author alone
     */
    #[Test]
    public function forgetsTheUpdateOfADeletedPost(): void
    {
        [$formerId, $newId, $lastId] = self::factory()->user->create_many(3);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();
        $stop = static fn(): never => throw new \RuntimeException('stopped.');
        add_action('pre_post_update', $stop);

        try {
            wp_update_post(['ID' => $id, 'post_title' => 'second title']);
            self::fail('the callback did not throw.');
        } catch (\RuntimeException) {
        }

        remove_action('pre_post_update', $stop);
        wp_delete_post($id, true);
        $announcements->calls = [];

        self::factory()->post->create(
            ['import_id' => $id, 'post_author' => $newId],
        );
        wp_update_post(['ID' => $id, 'post_title' => 'third title']);
        self::database()->update(
            self::database()->posts,
            ['post_author' => $lastId],
            ['ID' => $id],
        );
        clean_post_cache($id);
        wp_update_post(['ID' => $id, 'post_title' => 'fourth title']);

        self::assertSame(
            [['user', [self::object($newId)]]],
            $announcements->calls,
        );
    }

    /**
     * the action of the status gives the post as it was before the import,
     * and so does `wp_update_post()` for a field that it does not get
     */
    #[Test]
    public function announcesTheAuthorOfAnImportWhosePostItWithdraws(): void
    {
        [$formerId, $importedId] = self::factory()->user->create_many(2);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();

        self::withoutCleaning(static function () use ($id, $importedId): void {
            wp_update_post(['ID' => $id, 'post_author' => $importedId]);
            wp_update_post([
                'ID' => $id,
                'post_author' => $importedId,
                'post_status' => 'draft',
            ]);
        });

        self::assertSame(
            [
                ['user', [self::object($formerId), self::object($importedId)]],
                ['user', [self::object($importedId)]],
            ],
            $announcements->calls,
        );
    }

    /**
     * WordPress names the change by the post of the cache,
     * which an import left as it was before its own updates
     */
    #[Test]
    public function announcesTheAuthorOfAnImportThatTheNextUpdateReplaces(): void
    {
        [$formerId, $importedId, $newId] = self::factory()->user
            ->create_many(3);
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();
        self::withoutCleaning(static fn() => wp_update_post(
            ['ID' => $id, 'post_author' => $importedId],
        ));

        wp_update_post(['ID' => $id, 'post_author' => $newId]);
        wp_update_post(['ID' => $id, 'post_title' => 'another title']);

        self::assertSame(
            [
                ['user', [self::object($formerId), self::object($importedId)]],
                ['user', [self::object($importedId), self::object($newId)]],
            ],
            $announcements->calls,
        );
    }

    /**
     * a plugin may write a post through SQL and fire the action itself
     */
    #[Test]
    public function announcesTheAuthorsOfAnUpdateThatAPluginNames(): void
    {
        [$formerId, $newId] = self::factory()->user->create_many(2);
        $before = self::factory()->post
            ->create_and_get(['post_author' => $formerId]);
        self::assertInstanceOf(\WP_Post::class, $before);
        $announcements = self::listen();
        self::database()->update(
            self::database()->posts,
            ['post_author' => $newId],
            ['ID' => $before->ID],
        );

        do_action(
            'post_updated',
            $before->ID,
            get_post($before->ID),
            $before,
        );

        self::assertSame(
            [['user', [self::object($formerId), self::object($newId)]]],
            $announcements->calls,
        );
    }

    #[Test]
    public function announcesNothingAfterAnUpdateThatFailed(): void
    {
        $formerId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $formerId]);
        $announcements = self::listen();
        $stop = static fn(): never => throw new \RuntimeException('stopped.');
        add_action('pre_post_update', $stop);

        try {
            self::withoutCleaning(static fn() => wp_update_post([
                'ID' => $id,
                'post_author' => self::factory()->user->create(),
            ]));
            self::fail('the callback did not throw.');
        } catch (\RuntimeException) {
        }

        remove_action('pre_post_update', $stop);
        wp_update_post(['ID' => $id, 'post_title' => 'another title']);

        self::assertSame([], $announcements->calls);
    }

    /**
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesNoAuthorOfAPostThatStaysUnpublished(
        \Closure $make,
    ): void {
        $id = self::factory()->post->create([
            'post_author' => self::factory()->user->create(),
            'post_status' => 'draft',
        ]);
        $announcements = self::listen();

        $make(static fn() => wp_update_post(
            ['ID' => $id, 'post_status' => 'pending'],
        ));

        self::assertSame([], self::idsOf('user', $announcements));
    }

    /**
     * an attachment takes the status of its parent,
     * so a visitor sees its comments while the visitor sees the parent
     */
    #[Test]
    public function announcesTheCommentsOfTheAttachmentsOfAPost(): void
    {
        $id = self::factory()->post->create();
        $commentId = self::approvedComment(self::attachment($id));
        $announcements = self::listen();

        wp_update_post(['ID' => $id, 'post_status' => 'private']);

        self::assertContains(
            ['comment', [self::object($commentId)]],
            $announcements->calls,
        );
    }

    /**
     * WordPress fires `transition_post_status` for each update of a post,
     * and for none of an attachment
     *
     * @return iterable<string, array{array{
     *     post_status?: string,
     *     post_password?: string,
     *     post_parent?: int,
     * }, \Closure(\Closure(): mixed): mixed}>
     */
    public static function changesOfAnAttachment(): iterable
    {
        foreach (self::statesOfTheCleaning() as $name => [$make]) {
            yield "the status, {$name}" => [
                ['post_status' => 'private'],
                $make,
            ];
            yield "the password, {$name}" => [
                ['post_password' => 'secret'],
                $make,
            ];
            yield "the parent, {$name}" => [['post_parent' => 0], $make];
        }
    }

    /**
     * @param array{
     *     post_status?: string,
     *     post_password?: string,
     *     post_parent?: int,
     * } $fields
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('changesOfAnAttachment')]
    public function announcesTheCommentsOfAnAttachmentThatChanges(
        array $fields,
        \Closure $make,
    ): void {
        $draftId = self::factory()->post->create(['post_status' => 'draft']);
        $attachmentId = self::attachment($draftId);
        $commentId = self::approvedComment($attachmentId);
        $announcements = self::listen();

        $make(static fn() => wp_update_post(
            ['ID' => $attachmentId] + $fields,
        ));

        self::assertContains(
            ['comment', [self::object($commentId)]],
            $announcements->calls,
        );
    }

    /**
     * @param \Closure(\Closure(): mixed): mixed $make
     */
    #[Test]
    #[DataProvider('statesOfTheCleaning')]
    public function announcesNothingForAnAttachmentWhoseVisibilityStays(
        \Closure $make,
    ): void {
        $attachmentId = self::attachment(self::factory()->post->create());
        self::approvedComment($attachmentId);
        $announcements = self::listen();

        $make(static fn() => wp_update_post([
            'ID' => $attachmentId,
            'post_title' => 'another title',
        ]));

        self::assertSame([], $announcements->calls);
    }

    /**
     * a listener that reads the values anew gets those after the deletion:
     * WordPress keeps the number of the posts of an author,
     * which other code reads while the post still counts,
     * in its cache until the deletion ends
     */
    #[Test]
    public function announcesTheAuthorOfADeletedPostOnceNoPostCounts(): void
    {
        $authorId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        add_action(
            'delete_post',
            static function () use ($authorId): void {
                self::assertTrue(self::isPublicAuthor($authorId));
            },
        );
        self::listen();
        $seen = [];
        add_action(
            'zminna_values_changed',
            static function (string $source) use ($authorId, &$seen): void {
                if ($source === 'user') {
                    $seen[] = self::isPublicAuthor($authorId);
                }
            },
        );

        wp_delete_post($id, true);

        self::assertSame([false], $seen);
    }

    /**
     * WordPress leaves the attachments of a deleted attachment
     * with a parent that is gone, and reads them as published
     * once its cache forgets it
     */
    #[Test]
    public function announcesWhatDependsOnADeletedAttachment(): void
    {
        $draftId = self::factory()->post->create(['post_status' => 'draft']);
        $deletedId = self::attachment($draftId);
        self::approvedComment($deletedId);
        $innerId = self::attachment($deletedId);
        $commentId = self::approvedComment($innerId);
        $announcements = self::listen();
        $statuses = [];
        add_action(
            'zminna_values_changed',
            static function (
                string $source,
                ?array $argumentSets,
            ) use ($innerId, &$statuses): void {
                if (
                    self::arguments($argumentSets)
                        === [self::object($innerId)]
                ) {
                    $statuses[] = get_post_status($innerId);
                }
            },
            10,
            2,
        );

        wp_delete_attachment($deletedId, true);

        self::assertSame(['publish'], $statuses);
        self::assertContains(
            ['post', [self::object($innerId)]],
            $announcements->calls,
        );
        self::assertContains(
            (string) $commentId,
            self::idsOf('comment', $announcements),
        );
    }

    #[Test]
    public function announcesWhatDependsOnAnAttachmentDeletedWithoutCleaning(
    ): void {
        $deletedId = self::attachment(self::factory()->post->create());
        $innerId = self::attachment($deletedId);
        $announcements = self::listen();

        self::withoutCleaning(
            static fn() => wp_delete_attachment($deletedId, true),
        );

        self::assertContains(
            ['post', [self::object($innerId)]],
            $announcements->calls,
        );
    }

    /**
     * WordPress gives the attachments of a deleted post
     * the parent of the post through SQL, which cleans no cache
     */
    #[Test]
    public function announcesTheAttachmentsOfADeletedPost(): void
    {
        $id = self::factory()->post->create(['post_status' => 'draft']);
        $attachmentId = self::factory()->attachment->create([
            'post_parent' => $id,
            'post_mime_type' => 'image/jpeg',
        ]);
        $announcements = self::listen();

        wp_delete_post($id, true);

        self::assertContains(
            ['post', [self::object($attachmentId)]],
            $announcements->calls,
        );
    }

    private static function listen(): ActionSpy
    {
        (new PostChangeCallbacks(
            self::postChangeTracker(),
            new WordPressCacheCleaning(),
            new WordPressSites(),
        ))->addHooks();

        return self::announcements();
    }

    /**
     * the IDs that the announcements of the source name
     *
     * @return list<string>
     */
    private static function idsOf(
        string $source,
        ActionSpy $announcements,
    ): array {
        $ids = [];

        foreach ($announcements->calls as [$name, $argumentSets]) {
            self::assertIsArray($argumentSets);

            foreach ($name === $source ? $argumentSets : [] as $arguments) {
                self::assertIsArray($arguments);
                self::assertIsString($arguments['id'] ?? null);
                $ids[] = $arguments['id'];
            }
        }

        return $ids;
    }
}
