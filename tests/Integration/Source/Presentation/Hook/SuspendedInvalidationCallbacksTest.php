<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source\Presentation\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Presentation\Hook\ObjectChangeCallbacks;
use Polunich\Zminna\Source\Presentation\Hook\SuspendedInvalidationCallbacks;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Source\AnnouncementTestCase;

/**
 * the changes of posts and terms while WordPress cleans no cache,
 * and the same changes while it does, which `ObjectChangeCallbacks` announces
 */
final class SuspendedInvalidationCallbacksTest extends AnnouncementTestCase
{
    /**
     * each creates an object and gives its source, its ID and its change
     *
     * @return iterable<string, array{
     *     \Closure(): array{string, int, \Closure(): mixed},
     * }>
     */
    public static function changes(): iterable
    {
        yield 'post updated' => [static function (): array {
            $id = self::factory()->post->create();

            return ['post', $id, static fn() => wp_update_post(
                ['ID' => $id, 'post_title' => 'another title'],
            )];
        }];
        yield 'post deleted' => [static function (): array {
            $id = self::factory()->post->create();

            return ['post', $id, static fn() => wp_delete_post($id, true)];
        }];
        yield 'attachment updated' => [static function (): array {
            $id = self::factory()->attachment->create();

            return ['post', $id, static fn() => wp_update_post(
                ['ID' => $id, 'post_title' => 'another title'],
            )];
        }];
        yield 'attachment deleted' => [static function (): array {
            $id = self::factory()->attachment->create();

            return [
                'post',
                $id,
                static fn() => wp_delete_attachment($id, true),
            ];
        }];
        yield 'child of a deleted page' => [static function (): array {
            $parentId = self::factory()->post->create(['post_type' => 'page']);
            $id = self::factory()->post->create([
                'post_type' => 'page',
                'post_parent' => $parentId,
            ]);

            return [
                'post',
                $id,
                static fn() => wp_delete_post($parentId, true),
            ];
        }];
        yield 'post of a deleted user' => [static function (): array {
            $authorId = self::factory()->user->create();
            $newId = self::factory()->user->create();
            $id = self::factory()->post->create(['post_author' => $authorId]);

            return [
                'post',
                $id,
                static fn() => wp_delete_user($authorId, $newId),
            ];
        }];
        yield 'post deleted with its author' => [static function (): array {
            $authorId = self::factory()->user->create();
            $id = self::factory()->post->create([
                'post_author' => $authorId,
                'post_status' => 'trash',
            ]);

            return ['post', $id, static fn() => wp_delete_user($authorId)];
        }];
        yield 'category updated' => [static function (): array {
            $id = self::factory()->category->create();

            return ['term', $id, static fn() => wp_update_term(
                $id,
                'category',
                ['name' => 'another name'],
            )];
        }];
        yield 'category deleted' => [static function (): array {
            $id = self::factory()->category->create();

            return ['term', $id, static fn() => wp_delete_term($id, 'category')];
        }];
        yield 'child of a deleted category' => [static function (): array {
            $parentId = self::factory()->category->create();
            $id = self::factory()->category->create(['parent' => $parentId]);

            return [
                'term',
                $id,
                static fn() => wp_delete_term($parentId, 'category'),
            ];
        }];
        yield 'category given to a post' => [static function (): array {
            $id = self::factory()->category->create();
            $postId = self::factory()->post->create();

            return ['term', $id, static fn() => wp_set_object_terms(
                $postId,
                $id,
                'category',
                true,
            )];
        }];
    }

    /**
     * @param \Closure(): array{string, int, \Closure(): mixed} $create
     */
    #[Test]
    #[DataProvider('changes')]
    public function announcesAChangeWhileNoCacheIsCleanedOnce(
        \Closure $create,
    ): void {
        [$source, $id, $change] = $create();
        $announcements = self::listen();

        self::withoutCleaning($change);

        self::assertSame(1, self::timesNamed($source, $id, $announcements));
    }

    /**
     * @param \Closure(): array{string, int, \Closure(): mixed} $create
     */
    #[Test]
    #[DataProvider('changes')]
    public function announcesAChangeWhoseCachesAreCleanedOnce(
        \Closure $create,
    ): void {
        [$source, $id, $change] = $create();
        $announcements = self::listen();

        $change();

        self::assertSame(1, self::timesNamed($source, $id, $announcements));
    }

    /**
     * @return iterable<string, array{string, \Closure(): int}>
     */
    public static function creations(): iterable
    {
        yield 'post' => [
            'post',
            static fn(): int => self::factory()->post->create(),
        ];
        yield 'attachment' => [
            'post',
            static fn(): int => self::factory()->attachment->create(),
        ];
        yield 'term' => [
            'term',
            static fn(): int => self::factory()->term->create(),
        ];
    }

    /**
     * @param \Closure(): int $create
     */
    #[Test]
    #[DataProvider('creations')]
    public function announcesAnObjectCreatedWhileNoCacheIsCleaned(
        string $source,
        \Closure $create,
    ): void {
        $announcements = self::listen();

        $id = self::withoutCleaning($create);

        self::assertContains(
            [$source, [self::object($id)]],
            $announcements->calls,
        );
    }

    /**
     * a callback of the action before the change
     * may clean the cache of the user,
     * and WordPress moves the posts after it
     */
    #[Test]
    public function announcesThePostsOfADeletedUserOnceTheyMoved(): void
    {
        $authorId = self::factory()->user->create();
        $newId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $announcements = self::listen();
        $times = [];
        add_action(
            'delete_user',
            static function () use ($authorId, $id, $announcements, &$times): void {
                clean_user_cache($authorId);
                $times[] = self::timesNamed('post', $id, $announcements);
            },
            20,
        );

        self::withoutCleaning(static fn() => wp_delete_user($authorId, $newId));

        $times[] = self::timesNamed('post', $id, $announcements);
        self::assertSame([0, 1], $times);
    }

    #[Test]
    public function announcesThePostsOfAUserRemovedFromASite(): void
    {
        self::skipWithoutNetwork();
        $authorId = self::factory()->user->create();
        $newId = self::factory()->user->create();
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $announcements = self::listen();

        self::withoutCleaning(static fn() => remove_user_from_blog(
            $authorId,
            get_current_blog_id(),
            $newId,
        ));

        self::assertSame(1, self::timesNamed('post', $id, $announcements));
    }

    /**
     * a callback of the removal of a user from a site
     * removes the user from another site
     */
    #[Test]
    public function keepsThePostsOfARemovedUserApartOnEachSite(): void
    {
        self::skipWithoutNetwork();
        [$authorId, $newId] = self::factory()->user->create_many(2);
        $id = self::factory()->post->create(['post_author' => $authorId]);
        $siteId = self::factory()->blog->create();
        add_user_to_blog($siteId, $authorId, 'author');
        $announcements = self::listen();
        $callback = static function () use (
            $authorId,
            $newId,
            $siteId,
            &$callback,
        ): void {
            self::assertIsCallable($callback);
            remove_action('remove_user_from_blog', $callback, 20);
            remove_user_from_blog($authorId, $siteId, $newId);
        };
        add_action('remove_user_from_blog', $callback, 20);

        self::withoutCleaning(static fn() => remove_user_from_blog(
            $authorId,
            get_current_blog_id(),
            $newId,
        ));

        self::assertSame(1, self::timesNamed('post', $id, $announcements));
    }

    /**
     * a plugin that copies posts across a network
     * deletes the copy of a page with the page
     */
    #[Test]
    public function keepsTheChildrenOfADeletedPageApartOnEachSite(): void
    {
        self::skipWithoutNetwork();
        $parentId = self::factory()->post->create(['post_type' => 'page']);
        $id = self::factory()->post->create(
            ['post_type' => 'page', 'post_parent' => $parentId],
        );
        $siteId = self::factory()->blog->create();
        switch_to_blog($siteId);
        self::factory()->post->create(
            ['import_id' => $parentId, 'post_type' => 'page'],
        );
        restore_current_blog();
        $announcements = self::listen();
        $callback = static function () use (
            $parentId,
            $siteId,
            &$callback,
        ): void {
            self::assertIsCallable($callback);
            remove_action('delete_post', $callback);
            switch_to_blog($siteId);
            wp_delete_post($parentId, true);
            restore_current_blog();
        };
        add_action('delete_post', $callback);

        self::withoutCleaning(static fn() => wp_delete_post($parentId, true));

        self::assertSame(1, self::timesNamed('post', $id, $announcements));
    }

    #[Test]
    public function announcesNothingForATermThatIsInNoTaxonomy(): void
    {
        $announcements = self::listen();

        self::withoutCleaning(static function (): void {
            do_action('edited_term_taxonomy', PHP_INT_MAX);
            do_action('edited_term_taxonomy', null);
            do_action('edited_term_taxonomies', []);
        });

        self::assertSame([], $announcements->calls);
    }

    /**
     * how many times the announcements of the source name the object
     */
    private static function timesNamed(
        string $source,
        int $id,
        ActionSpy $announcements,
    ): int {
        $times = 0;

        foreach ($announcements->calls as [$name, $argumentSets]) {
            if ($name === $source) {
                self::assertIsArray($argumentSets);
                $times += count(
                    array_keys($argumentSets, self::object($id), true),
                );
            }
        }

        return $times;
    }

    private static function listen(): ActionSpy
    {
        (new ObjectChangeCallbacks(
            self::objectAnnouncer(),
            self::metaChangeTracker(),
            new WordPressSites(),
        ))->addHooks();
        (new SuspendedInvalidationCallbacks(
            self::suspendedChangeTracker(),
        ))->addHooks();

        return self::announcements();
    }
}
