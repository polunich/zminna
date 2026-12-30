<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\Bogo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo\PostGroups;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin\TranslationRows;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\TranslationChangeListenerSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;

final class PostGroupsTest extends WordPressTestCase
{
    /**
     * the posts of a group hold the `guid` of the original one,
     * itself included
     */
    #[Test]
    public function givesThePostsWithTheSameOriginalAndTheirLocales(): void
    {
        $id = self::createPost('en_US', 'https://example.org/?p=1');
        $germanId = self::createPost('de_DE', 'https://example.org/?p=1');
        $otherId = self::createPost('pt_PT_ao90', 'https://example.org/?p=2');

        self::assertSame(
            [
                $id => [$id => 'en-US', $germanId => 'de-DE'],
                $germanId => [$id => 'en-US', $germanId => 'de-DE'],
                $otherId => [$otherId => 'pt-PT-ao1990'],
            ],
            self::rows(self::postGroups()
                ->translations([$id, $germanId, $otherId])),
        );
    }

    /**
     * the original one holds neither its locale nor an original
     */
    #[Test]
    public function givesAPostThatNamesTheIdOfTheOriginalOne(): void
    {
        $id = self::factory()->post->create();
        $germanId = self::createPost('de_DE', (string) $id);
        $group = [$id => 'en-US', $germanId => 'de-DE'];

        self::assertSame(
            [$id => $group, $germanId => $group],
            self::rows(self::postGroups()
                ->translations([$id, $germanId])),
        );
    }

    /**
     * @return iterable<string, array{\Closure(int): mixed}>
     */
    public static function removals(): iterable
    {
        yield 'to the trash' => [wp_trash_post(...)];
        yield 'for good' => [
            static fn(int $id): mixed => wp_delete_post($id, true),
        ];
    }

    /**
     * the translations go on naming the original post
     *
     * @param \Closure(int): mixed $remove
     */
    #[Test]
    #[DataProvider('removals')]
    public function leavesOutAnOriginalPostThatWasRemoved(
        \Closure $remove,
    ): void {
        $id = self::factory()->post->create();
        $newId = self::createPost('en_US', (string) $id);
        $germanId = self::createPost('de_DE', (string) $id);
        $remove($id);

        self::assertSame(
            [$germanId => [$newId => 'en-US', $germanId => 'de-DE']],
            self::rows(self::postGroups()
                ->translations([$germanId])),
        );
    }

    /**
     * the dates of two german posts in the order of their creation,
     * and which of the two is the latest one
     *
     * @return iterable<string, array{array{string, string}, 0|1}>
     */
    public static function datesOfTwoPosts(): iterable
    {
        yield 'later date of the first one' => [
            ['2026-02-01 00:00:00', '2026-01-01 00:00:00'],
            0,
        ];
        yield 'one date' => [
            ['2026-01-01 00:00:00', '2026-01-01 00:00:00'],
            1,
        ];
    }

    /**
     * Bogo shows the latest one
     *
     * @param array{string, string} $dates
     * @param 0|1 $latest
     */
    #[Test]
    #[DataProvider('datesOfTwoPosts')]
    public function givesTheLatestOfSeveralPostsInOneLocaleFirst(
        array $dates,
        int $latest,
    ): void {
        $id = self::createPost('en_US', 'a');
        $germanIds = [
            self::createPost('de_DE', 'a', $dates[0]),
            self::createPost('de_DE', 'a', $dates[1]),
        ];

        $rows = TranslationRows::of(self::postGroups()->translations([$id]));

        self::assertSame(
            [$germanIds[$latest], $germanIds[1 - $latest]],
            array_keys($rows[$id], 'de-DE', true),
        );
    }

    /**
     * Bogo passes over a post in the trash, which a tag may still name
     */
    #[Test]
    public function leavesOutAPostInTheTrashButForItself(): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::createPost('de_DE', 'a');
        wp_trash_post($id);

        self::assertSame(
            [
                $id => [$id => 'en-US', $germanId => 'de-DE'],
                $germanId => [$germanId => 'de-DE'],
            ],
            self::rows(self::postGroups()->translations([$id, $germanId])),
        );
    }

    /**
     * code may store any value under the key
     */
    #[Test]
    public function givesAPostWhoseOriginalIsNoTextAlone(): void
    {
        $postGroups = self::postGroups();
        $id = self::factory()->post->create();

        add_post_meta($id, '_original_post', ['a']);

        self::assertSame(
            [$id => [$id => 'en-US']],
            self::rows($postGroups->translations([$id])),
        );
    }

    #[Test]
    public function givesNoPostOfAnotherTypeOrOfALocaleThatTheSiteDoesNotHave(): void
    {
        $original = 'https://example.org/?p=1';
        $id = self::createPost('en_US', $original);
        $frenchId = self::createPost('fr_FR', $original);
        $pageId = self::factory()->post->create([
            'post_type' => 'page',
            'meta_input' => [
                '_locale' => 'de_DE',
                '_original_post' => $original,
            ],
        ]);

        self::assertSame(
            [$id => [$id => 'en-US']],
            self::rows(self::postGroups()->translations([$id, $frenchId])),
        );
        self::assertSame(
            [$pageId => [$pageId => 'de-DE']],
            self::rows(self::postGroups()->translations([$pageId])),
        );
    }

    /**
     * code may let a visitor read a post that is not public
     */
    #[Test]
    public function givesAPostThatIsNotPublic(): void
    {
        $id = self::createPost('en_US', 'https://example.org/?p=1');
        $draftId = self::createPost('de_DE', 'https://example.org/?p=1');
        wp_update_post(['ID' => $draftId, 'post_status' => 'draft']);

        self::assertSame(
            [$id => [$id => 'en-US', $draftId => 'de-DE']],
            self::rows(self::postGroups()
                ->translations([$id])),
        );
    }

    /**
     * WordPress reads no more than five posts at once by default
     */
    #[Test]
    public function findsTheTranslationsOfAnyNumberOfPosts(): void
    {
        $ids = [
            self::createPost('en_US', 'a'),
            self::createPost('en_US', 'b'),
            self::createPost('en_US', 'c'),
        ];
        $germanIds = [
            self::createPost('de_DE', 'a'),
            self::createPost('de_DE', 'b'),
            self::createPost('de_DE', 'c'),
        ];

        $translations = self::postGroups()
            ->translations($ids);

        self::assertSame(
            [
                $ids[0] => [$ids[0] => 'en-US', $germanIds[0] => 'de-DE'],
                $ids[1] => [$ids[1] => 'en-US', $germanIds[1] => 'de-DE'],
                $ids[2] => [$ids[2] => 'en-US', $germanIds[2] => 'de-DE'],
            ],
            self::rows($translations),
        );
    }

    #[Test]
    public function loadsTheTranslationsOfAllPostsAtOnce(): void
    {
        $few = self::createTranslations(2);
        $many = self::createTranslations(5);
        $postGroups = self::postGroups();

        self::assertSame(
            self::queryCount(
                static fn() => $postGroups->translations($few),
            ),
            self::queryCount(
                static fn() => $postGroups->translations($many),
            ),
        );
    }

    /**
     * the database compares the texts without regard to their case
     */
    #[Test]
    public function keepsGroupsApartWhoseTextsDifferInCaseAlone(): void
    {
        $id = self::createPost('en_US', 'https://example.org/?p=a');
        self::createPost('de_DE', 'https://example.org/?p=A');

        self::assertSame(
            [$id => [$id => 'en-US']],
            self::rows(self::postGroups()->translations([$id])),
        );
    }

    /**
     * Bogo may keep the metas of a group on a post of a type
     * that the site no longer translates
     */
    #[Test]
    public function givesNoPostOfATypeThatBogoDoesNotTranslate(): void
    {
        $id = self::factory()->post->create([
            'post_type' => 'attachment',
            'meta_input' => ['_locale' => 'de_DE', '_original_post' => 'a'],
        ]);
        $postGroups = self::postGroups();
        $translations = null;

        $searchCount = self::searchCount(
            static function () use ($postGroups, $id, &$translations): void {
                $translations = $postGroups->translations([$id]);
            },
        );

        self::assertSame([], $translations);
        self::assertSame(0, $searchCount);
    }

    /**
     * the search goes through the groups of the whole site
     */
    #[Test]
    public function searchesForThePostsOfAGroupOnceInARequest(): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::createPost('de_DE', 'a');
        $otherId = self::createPost('en_US', 'b');
        $postGroups = self::postGroups();

        self::assertSame(1, self::searchCount(
            static fn() => $postGroups->translations([$id]),
        ));
        self::assertSame(0, self::searchCount(
            static fn() => $postGroups->translations([$germanId]),
        ));
        self::assertSame(1, self::searchCount(
            static fn() => $postGroups->translations([$id, $otherId]),
        ));
    }

    /**
     * most posts of a site may have no translation
     */
    #[Test]
    public function searchesOnceForThePostsOfAPostWithoutTranslations(): void
    {
        $id = self::factory()->post->create();
        $postGroups = self::postGroups();
        $search = static fn() => $postGroups->translations([$id]);

        self::assertSame(1, self::searchCount($search));
        self::assertSame(0, self::searchCount($search));
    }

    #[Test]
    public function searchesNoMoreAsAnotherMetaGetsTheTextOfAGroup(): void
    {
        $id = self::createPost('en_US', 'a');
        $postGroups = self::postGroups();
        $search = static fn() => $postGroups->translations([$id]);
        self::assertSame(1, self::searchCount($search));

        add_post_meta($id, 'color', 'a');

        self::assertSame(0, self::searchCount($search));
    }

    #[Test]
    public function searchesAgainAfterAFlushOfTheCache(): void
    {
        $id = self::createPost('en_US', 'a');
        $runtimeCache = new RuntimeCacheStub();
        $postGroups = self::postGroups($runtimeCache);
        $search = static fn() => $postGroups->translations([$id]);
        self::assertSame(1, self::searchCount($search));

        $runtimeCache->lastFlushTime = '0.25 2';

        self::assertSame(1, self::searchCount($search));
    }

    /**
     * @return iterable<string, array{\Closure(int): mixed}>
     */
    public static function waysIntoAGroup(): iterable
    {
        yield 'post without a group' => [
            static fn(int $id): mixed
                => add_post_meta($id, '_original_post', 'a'),
        ];
        yield 'post of another group' => [
            static function (int $id): void {
                add_post_meta($id, '_original_post', 'b');
                update_post_meta($id, '_original_post', 'a');
            },
        ];
    }

    /**
     * @param \Closure(int): mixed $join
     */
    #[Test]
    #[DataProvider('waysIntoAGroup')]
    public function givesAPostThatJoinsAGroupReadBefore(\Closure $join): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::factory()->post->create(
            ['meta_input' => ['_locale' => 'de_DE']],
        );
        $postGroups = self::postGroups();
        self::assertSame(
            [$id => [$id => 'en-US']],
            self::rows($postGroups->translations([$id])),
        );

        $join($germanId);

        self::assertSame(
            [$id => [$id => 'en-US', $germanId => 'de-DE']],
            self::rows($postGroups->translations([$id])),
        );
    }

    /**
     * a callback of any priority may read the translations
     *
     * @param \Closure(int): mixed $join
     */
    #[Test]
    #[DataProvider('waysIntoAGroup')]
    public function givesAPostThatJoinsAGroupToTheCallbacksOfTheHook(
        \Closure $join,
    ): void {
        $id = self::createPost('en_US', 'a');
        $germanId = self::factory()->post->create(
            ['meta_input' => ['_locale' => 'de_DE']],
        );
        $postGroups = self::postGroups();
        $postGroups->translations([$id]);
        $translations = [];
        $read = static function () use (
            $postGroups,
            $id,
            &$translations,
        ): void {
            $translations = $postGroups->translations([$id]);
        };
        add_action('added_post_meta', $read, 1);
        add_action('updated_post_meta', $read, 1);

        $join($germanId);

        self::assertSame(
            [$id => [$id => 'en-US', $germanId => 'de-DE']],
            self::rows($translations),
        );
    }

    /**
     * @return iterable<string, array{\Closure(int): mixed}>
     */
    public static function waysOutOfAGroup(): iterable
    {
        yield 'another group' => [
            static fn(int $id): mixed
                => update_post_meta($id, '_original_post', 'b'),
        ];
        yield 'no group' => [
            static fn(int $id): mixed
                => delete_post_meta($id, '_original_post'),
        ];
        yield 'deletion' => [
            static fn(int $id): mixed => wp_delete_post($id, true),
        ];
    }

    /**
     * @param \Closure(int): mixed $leave
     */
    #[Test]
    #[DataProvider('waysOutOfAGroup')]
    public function leavesOutAPostThatLeavesAGroupReadBefore(
        \Closure $leave,
    ): void {
        $id = self::createPost('en_US', 'a');
        $germanId = self::createPost('de_DE', 'a');
        $postGroups = self::postGroups();
        self::assertSame(
            [$id => [$id => 'en-US', $germanId => 'de-DE']],
            self::rows($postGroups->translations([$id])),
        );

        $leave($germanId);

        self::assertSame(
            [$id => [$id => 'en-US']],
            self::rows($postGroups->translations([$id])),
        );
    }

    /**
     * posts of two sites may have one ID,
     * and one original where a site was made as a copy of the other
     */
    #[Test]
    public function keepsTheGroupsOfEachSiteApart(): void
    {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        $id = self::createPost('en_US', 'a');
        $postGroups = self::postGroups();
        switch_to_blog($siteId);

        try {
            $otherId = self::createPost('en_US', 'a');
            $germanId = self::createPost('de_DE', 'a');
            restore_current_blog();
            $translations = $postGroups->translations([$id]);
            switch_to_blog($siteId);
            $otherTranslations = $postGroups->translations([$otherId]);
        } finally {
            restore_current_blog();
        }

        self::assertSame([$id => [$id => 'en-US']], self::rows($translations));
        self::assertSame(
            [$otherId => [$otherId => 'en-US', $germanId => 'de-DE']],
            self::rows($otherTranslations),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function queries(): iterable
    {
        yield 'search for the posts of a group' => ['meta_value IN'];
        yield 'read of the posts' => ['posts WHERE ID IN'];
        yield 'read of their metas' => ['post_id, meta_key'];
    }

    /**
     * a group that is not read looks as one of the post alone,
     * and the next read finds it
     */
    #[Test]
    #[DataProvider('queries')]
    public function tellsThatTheDatabaseFailed(string $query): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::createPost('de_DE', 'a');
        $postGroups = self::postGroups();
        wp_cache_flush();
        $exception = null;

        try {
            self::withBrokenQueries(
                $query,
                static fn() => $postGroups->translations([$id]),
            );
        } catch (ObjectReadException $exception) {
        }

        self::assertInstanceOf(ObjectReadException::class, $exception);
        wp_cache_flush();
        self::assertSame(
            [$id => [$id => 'en-US', $germanId => 'de-DE']],
            self::rows($postGroups->translations([$id])),
        );
    }

    /**
     * a part of the group in place of the whole one would hide the others
     */
    #[Test]
    #[DataProvider('queries')]
    public function tellsThatTheDatabaseFailedToGiveThePostsOfAChange(
        string $query,
    ): void {
        $id = self::createPost('en_US', 'a');
        self::createPost('de_DE', 'a');
        $runtimeCache = new RuntimeCacheStub();
        $listener = new TranslationChangeListenerSpy();
        self::postGroups($runtimeCache)->addChangeListener($listener);
        update_post_meta($id, '_locale', 'de_DE');
        wp_cache_flush();
        $runtimeCache->lastFlushTime = '0.25 2';

        $this->expectException(ObjectReadException::class);

        self::withBrokenQueries(
            $query,
            $listener->changes[0]->objectIds(...),
        );
    }

    #[Test]
    public function tellsOfTheGroupThatAPostLeavesAndOfTheOneThatItJoins(): void
    {
        $id = self::createPost('en_US', 'a');
        $formerId = self::createPost('de_DE', 'a');
        $newId = self::createPost('de_DE', 'b');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        update_post_meta($id, '_original_post', 'b');

        self::assertSame(
            [
                ['changing', 'post', [$id, $formerId]],
                ['changed', 'post', [$id, $newId]],
            ],
            $listener->rows,
        );
        self::assertSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * other code may change a post within the change of another one
     */
    #[Test]
    public function tellsTheChangesOfTwoPostsApart(): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::createPost('de_DE', 'a');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        add_post_meta($id, '_original_post', 'b');
        add_post_meta($germanId, '_original_post', 'b');

        self::assertNotSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * the group that the post leaves in the end is the one of other code
     */
    #[Test]
    public function tellsOfTheGroupThatOtherCodeMovesThePostToOnTheHook(): void
    {
        $id = self::createPost('en_US', 'a');
        $otherId = self::createPost('de_DE', 'c');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);
        $move = static function () use ($id, &$move): void {
            remove_action('update_post_meta', $move, 20);
            update_post_meta($id, '_original_post', 'c');
        };
        add_action('update_post_meta', $move, 20);

        update_post_meta($id, '_original_post', 'b');

        self::assertSame(
            [
                ['changing', 'post', [$id]],
                ['changed', 'post', [$id, $otherId]],
                ['changing', 'post', [$id, $otherId]],
                ['changed', 'post', [$id]],
            ],
            $listener->rows,
        );
    }

    /**
     * a former translation shows again in its locale
     * where the latest one leaves
     */
    #[Test]
    public function tellsOfEachOfSeveralPostsInOneLocale(): void
    {
        $id = self::createPost('en_US', 'a');
        $formerId = self::createPost('de_DE', 'a', '2026-01-01 00:00:00');
        $latestId = self::createPost('de_DE', 'a', '2026-02-01 00:00:00');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        update_post_meta($id, '_locale', 'fr_FR');

        self::assertSame(
            [
                ['changing', 'post', [$id, $formerId, $latestId]],
                ['changed', 'post', [$id, $formerId, $latestId]],
            ],
            $listener->rows,
        );
    }

    #[Test]
    public function tellsOfAPostThatGetsItsFirstGroupAndLocale(): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::factory()->post->create();
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        add_post_meta($germanId, '_original_post', 'a');
        add_post_meta($germanId, '_locale', 'de_DE');

        self::assertSame(
            [
                ['changed', 'post', [$id, $germanId]],
                ['changed', 'post', [$id, $germanId]],
            ],
            $listener->rows,
        );
    }

    /**
     * WordPress deletes the metas of the post one by one, its locale first
     */
    #[Test]
    public function tellsOfTheGroupOfAPostThatIsDeleted(): void
    {
        $id = self::createPost('en_US', 'a');
        $germanId = self::createPost('de_DE', 'a');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        wp_delete_post($germanId, true);

        self::assertSame(
            [
                ['changing', 'post', [$id, $germanId]],
                ['changed', 'post', [$id, $germanId]],
                ['changing', 'post', [$id, $germanId]],
                ['changed', 'post', [$germanId]],
            ],
            $listener->rows,
        );
    }

    #[Test]
    public function tellsOfEveryPostWhereTheGroupsOfAllAreDeleted(): void
    {
        self::createPost('de_DE', 'a');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        delete_post_meta_by_key('_original_post');

        self::assertSame(
            [['changing', 'post', null], ['changed', 'post', null]],
            $listener->rows,
        );
    }

    /**
     * a tag shows a post of such a type itself, whatever its metas hold
     */
    #[Test]
    public function tellsOfNoPostOfATypeThatBogoDoesNotTranslate(): void
    {
        $id = self::factory()->attachment->create();
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        add_post_meta($id, '_locale', 'de_DE');

        self::assertSame([['changed', 'post', []]], $listener->rows);
    }

    #[Test]
    public function tellsOfNoOtherMeta(): void
    {
        $id = self::createPost('de_DE', 'a');
        $listener = new TranslationChangeListenerSpy();
        self::postGroups()->addChangeListener($listener);

        add_post_meta($id, 'price', '5');
        update_post_meta($id, 'price', '6');
        delete_post_meta($id, 'price');

        self::assertSame([], $listener->rows);
    }

    /**
     * how many times the call has the database search for the posts
     * that hold a text
     */
    private static function searchCount(\Closure $call): int
    {
        $count = 0;
        $record = static function (string $query) use (&$count): string {
            $count += (int) str_contains($query, 'meta_value IN');

            return $query;
        };
        add_filter('query', $record);

        try {
            $call();
        } finally {
            remove_filter('query', $record);
        }

        return $count;
    }

    /**
     * a post in the locale that translates the original
     */
    private static function createPost(
        string $locale,
        string $original,
        string $date = '2026-01-01 00:00:00',
    ): int {
        return self::factory()->post->create([
            'post_date' => $date,
            'meta_input' => [
                '_locale' => $locale,
                '_original_post' => $original,
            ],
        ]);
    }

    /**
     * the IDs of as many german posts,
     * each of which translates another post and holds its ID
     *
     * @return non-empty-list<int>
     */
    private static function createTranslations(int $count): array
    {
        $ids = array_map(
            static fn(int $id): int => self::createPost('de_DE', (string) $id),
            array_values(self::factory()->post->create_many($count)),
        );
        self::assertNotEmpty($ids);

        return $ids;
    }

    /**
     * the translations of each post in the order of their IDs:
     * the order of translations into different locales means nothing
     *
     * @param array<int, array<int, Locale>> $translations
     *
     * @return array<int, array<int, string>>
     */
    private static function rows(array $translations): array
    {
        return array_map(
            static function (array $identifiers): array {
                ksort($identifiers);

                return $identifiers;
            },
            TranslationRows::of($translations),
        );
    }

    private static function postGroups(
        RuntimeCacheStub $runtimeCache = new RuntimeCacheStub(),
    ): PostGroups {
        $postGroups = new PostGroups(
            new PluginFunctionsSpy([
                'bogo_get_post_locale' => static function (int $id): mixed {
                    $locale = get_post_meta($id, '_locale', true);

                    return $locale === '' ? 'en_US' : $locale;
                },
                'bogo_is_available_locale' => static fn(mixed $locale): bool
                    => in_array(
                        $locale,
                        ['en_US', 'de_DE', 'pt_PT_ao90'],
                        true,
                    ),
                'bogo_is_localizable_post_type' => static fn(mixed $type): bool
                    => in_array($type, ['post', 'page'], true),
            ]),
            new GuardedHookCallbacks(),
            new WordPressSites(),
            $runtimeCache,
        );
        $postGroups->addHooks();

        return $postGroups;
    }
}
