<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Source;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslations;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Shared\Infrastructure\WordPressCurrentHooks;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Source\Application\DependentObject\DependentObjects;
use Polunich\Zminna\Source\Application\DependentObject\PostChangeTracker;
use Polunich\Zminna\Source\Application\ObjectChange\MetaChangeTracker;
use Polunich\Zminna\Source\Application\ObjectChange\ObjectAnnouncer;
use Polunich\Zminna\Source\Application\SuspendedInvalidation\SuspendedChangeTracker;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Infrastructure\DependentObject\WordPressDirectDependents;
use Polunich\Zminna\Source\Infrastructure\DependentObject\WordPressStoredPosts;
use Polunich\Zminna\Source\Infrastructure\Object\Comments;
use Polunich\Zminna\Source\Infrastructure\Object\Posts;
use Polunich\Zminna\Source\Infrastructure\Object\Terms;
use Polunich\Zminna\Source\Infrastructure\Object\Users;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressCacheCleaning;
use Polunich\Zminna\Source\Infrastructure\ObjectChange\WordPressStoredMetaEntries;
use Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation\WordPressPostIds;
use Polunich\Zminna\Source\Infrastructure\SuspendedInvalidation\WordPressTermIds;
use Polunich\Zminna\Source\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Source\Infrastructure\WordPressHooks;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

/**
 * a test of what a change of WordPress announces,
 * with the trackers that a site without a translation plugin has
 */
abstract class AnnouncementTestCase extends WordPressTestCase
{
    /**
     * the arguments that every value of the object holds
     *
     * @return array<string, string>
     */
    protected static function object(int $id): array
    {
        return ['id' => (string) $id];
    }

    /**
     * records what is announced, each argument set as its arguments
     */
    protected static function announcements(): ActionSpy
    {
        $spy = new ActionSpy();
        add_action(
            'zminna_values_changed',
            static fn(string $source, ?array $argumentSets) => $spy->record(
                $source,
                self::arguments($argumentSets),
            ),
            10,
            2,
        );

        return $spy;
    }

    /**
     * makes the change while WordPress cleans no cache,
     * and gives what it returns
     *
     * @template T
     *
     * @param \Closure(): T $change
     *
     * @return T
     */
    protected static function withoutCleaning(\Closure $change): mixed
    {
        wp_suspend_cache_invalidation();

        try {
            return $change();
        } finally {
            wp_suspend_cache_invalidation(false);
        }
    }

    /**
     * the announcer of a site with the translation plugin,
     * or of one without any
     */
    protected static function objectAnnouncer(
        ?TranslationPlugin $plugin = null,
    ): ObjectAnnouncer {
        return new ObjectAnnouncer(
            new AnnounceChange(
                self::reader(),
                new WordPressHooks(new WordPressCurrentHooks()),
            ),
            self::objectTranslations($plugin),
            new WordPressFailureReports(),
        );
    }

    protected static function objectTranslations(
        ?TranslationPlugin $plugin,
    ): ObjectTranslations {
        return new ObjectTranslations(new Plugins(
            $plugin === null ? [] : [$plugin],
            Extensions::calls(),
        ));
    }

    /**
     * the arguments of each argument set, or null for null
     *
     * @param array<mixed>|null $argumentSets
     *
     * @return list<array<string, string>>|null
     */
    protected static function arguments(?array $argumentSets): ?array
    {
        if ($argumentSets === null) {
            return null;
        }

        $arguments = [];

        foreach ($argumentSets as $argumentSet) {
            self::assertInstanceOf(ArgumentSet::class, $argumentSet);
            $arguments[] = $argumentSet->toArray();
        }

        return $arguments;
    }

    protected static function postChangeTracker(): PostChangeTracker
    {
        return new PostChangeTracker(
            self::objectAnnouncer(),
            new DependentObjects(new WordPressDirectDependents(
                [new Posts(), new Terms(), new Comments(), new Users()],
            )),
            new WordPressStoredPosts(),
            new WordPressCacheCleaning(),
            new WordPressSites(),
        );
    }

    protected static function suspendedChangeTracker(): SuspendedChangeTracker
    {
        return new SuspendedChangeTracker(
            self::objectAnnouncer(),
            new WordPressCacheCleaning(),
            new WordPressPostIds(),
            new WordPressTermIds(),
            new WordPressSites(),
        );
    }

    protected static function metaChangeTracker(): MetaChangeTracker
    {
        return new MetaChangeTracker(
            self::objectAnnouncer(),
            new WordPressStoredMetaEntries(),
            new WordPressSites(),
        );
    }

    protected static function attachment(int $parentId): int
    {
        return self::factory()->attachment->create([
            'post_parent' => $parentId,
            'post_mime_type' => 'image/jpeg',
        ]);
    }

    protected static function approvedComment(int $postId): int
    {
        return self::factory()->comment->create([
            'comment_post_ID' => $postId,
            'comment_approved' => '1',
        ]);
    }

    protected static function isPublicAuthor(int $id): bool
    {
        $user = get_userdata($id);
        self::assertInstanceOf(\WP_User::class, $user);

        return (new Users())->publicIds([$id => $user]) !== [];
    }
}
