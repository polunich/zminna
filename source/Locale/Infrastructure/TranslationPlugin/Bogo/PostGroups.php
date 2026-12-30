<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Bogo;

use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Application\RuntimeCache;
use Polunich\Zminna\Shared\Application\RuntimeCachedObject;
use Polunich\Zminna\Shared\Application\Sites;
use Polunich\Zminna\Shared\Domain\ObjectIds;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\Database;

/**
 * the posts that translate each other in Bogo.
 * a post has one locale, and those of a group hold one text
 * under the meta key `_original_post`: the `guid` of the original post,
 * or its ID, which the original one itself does not hold.
 *
 * the value of a meta has no index,
 * so that the database goes through every group to find the posts of one:
 * those of a text are looked for once and remembered for the request
 *
 * @internal
 */
final readonly class PostGroups
{
    private const ORIGINAL_KEY = '_original_post';
    private const LOCALE_KEY = '_locale';

    /**
     * the IDs of the posts found by the text that they hold,
     * by the ID of the site and the text.
     * a post may hold another text since,
     * which is seen as its own meta is read
     *
     * @var RuntimeCachedObject<\ArrayObject<string, list<int>>>
     */
    private RuntimeCachedObject $foundIds;

    public function __construct(
        private PluginFunctions $functions,
        private HookCallbacks $hookCallbacks,
        private Sites $sites,
        RuntimeCache $runtimeCache,
    ) {
        $this->foundIds = new RuntimeCachedObject(
            $runtimeCache,
            self::noIds(...),
        );
    }

    /**
     * forgets the posts of a text as another post gets it,
     * before any other callback reads them
     */
    public function addHooks(): void
    {
        $forget = function (
            mixed $metaId,
            mixed $postId,
            mixed $key,
            mixed $value,
        ): void {
            if ($key === self::ORIGINAL_KEY && is_scalar($value)) {
                $this->foundIds->current()
                    ->offsetUnset($this->foundIdsKey((string) $value));
            }
        };

        foreach (['added_post_meta', 'updated_post_meta'] as $hookName) {
            $this->hookCallbacks->add($hookName, $forget, PHP_INT_MIN, 4);
        }
    }

    /**
     * the group of a post changes with its meta.
     * the listener hears of a change that is about to come last,
     * since other code may move the post on the same hook.
     * where WordPress deletes a key from every post at once,
     * its hooks name no post, and the change is one of any post
     */
    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $begin = function (mixed ...$arguments) use ($listener): void {
            $change = $this->change($arguments);

            if ($change !== null) {
                $listener->onTranslationsChanging($change);
            }
        };
        $end = function (mixed ...$arguments) use ($listener): void {
            $change = $this->change($arguments);

            if ($change !== null) {
                $listener->onTranslationsChanged($change);
            }
        };

        foreach (['update_post_meta', 'delete_post_meta'] as $hookName) {
            $this->hookCallbacks->add($hookName, $begin, PHP_INT_MAX, 3);
        }

        foreach (
            ['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hookName
        ) {
            $this->hookCallbacks->add($hookName, $end, 10, 3);
        }
    }

    /**
     * `bogo_get_post_translations()` takes a query for each post
     * and remembers its answer whatever changes later,
     * so the posts are read here, with one query for all the groups
     *
     * @param list<int> $ids
     *
     * @return array<int, array<int, Locale>> as
     *         `ObjectTranslationPlugin::translations()` gives them
     *
     * @throws ObjectReadException
     */
    public function translations(array $ids): array
    {
        return Database::current()->resultOf(function () use ($ids): array {
            $originals = $this->originals($ids);
            $memberIds = $this->memberIds($originals);
            $translations = [];

            foreach ($originals as $id => $original) {
                $locale = $this->locale($id);

                if ($locale !== null) {
                    // a post that Bogo passes over is still in its own group
                    $translations[$id] = $this->localesById(
                        $memberIds[$original],
                        get_post_type($id),
                    ) + [$id => $locale];
                }
            }

            return $translations;
        });
    }

    /**
     * the IDs of the posts in the group of the post, itself among them,
     * also of those that Bogo passes over for a later one in their locale;
     * none for a post of a type that Bogo does not translate
     *
     * @return list<int>
     *
     * @throws ObjectReadException
     */
    private function groupIds(int $id): array
    {
        return Database::current()->resultOf(function () use ($id): array {
            $memberIds = $this->memberIds($this->originals([$id]));

            return array_merge(...array_values($memberIds));
        });
    }

    /**
     * the text of the group of each post
     * that is of a type which Bogo translates
     *
     * @param list<int> $ids
     *
     * @return array<int, string> by the ID of the post
     */
    private function originals(array $ids): array
    {
        _prime_post_caches($ids, false, true);
        $originals = [];

        foreach ($ids as $id) {
            $isTranslated = $this->functions->call(
                'bogo_is_localizable_post_type',
                get_post_type($id),
            );

            if ($isTranslated === true) {
                $originals[$id] = self::original($id);
            }
        }

        return $originals;
    }

    /**
     * the IDs of the posts of each group, the latest post first,
     * as Bogo takes the latest one of several in one locale;
     * the posts and their metas are in the cache of WordPress after it
     *
     * @param array<string> $originals the text of each group
     *
     * @return array<array-key, list<int>> by the text of the group
     *
     * @throws ObjectReadException
     */
    private function memberIds(array $originals): array
    {
        $originals = array_values(array_unique($originals));
        $candidateIds = $this->idsHolding($originals);

        foreach ($originals as $original) {
            $candidateIds[$original] = [
                ...$candidateIds[$original],
                // the original post of a group that is named by its ID
                ...ObjectIds::idsFrom($original),
            ];
        }

        $everyId = array_merge(...array_values($candidateIds));
        _prime_post_caches(array_values(array_unique($everyId)), false, true);
        $memberIds = [];

        foreach ($originals as $original) {
            $dates = [];

            foreach ($candidateIds[$original] as $id) {
                $post = get_post($id);

                if (
                    $post instanceof \WP_Post
                    && self::original($id) === $original
                ) {
                    $dates[$id] = $post->post_date;
                }
            }

            uksort(
                $dates,
                static fn(int $a, int $b): int
                    => [$dates[$b], $b] <=> [$dates[$a], $a],
            );
            $memberIds[$original] = array_keys($dates);
        }

        return $memberIds;
    }

    /**
     * the IDs of the posts that hold each text under the meta key
     *
     * @param list<string> $originals
     *
     * @return array<array-key, list<int>> by the text
     *
     * @throws ObjectReadException
     */
    private function idsHolding(array $originals): array
    {
        $foundIds = $this->foundIds->current();
        $soughtOriginals = array_values(array_filter(
            $originals,
            fn(string $original): bool
                => !isset($foundIds[$this->foundIdsKey($original)]),
        ));

        foreach (self::storedIds($soughtOriginals) as $original => $ids) {
            $foundIds[$this->foundIdsKey((string) $original)] = $ids;
        }

        $idsByOriginal = [];

        foreach ($originals as $original) {
            $idsByOriginal[$original]
                = $foundIds[$this->foundIdsKey($original)] ?? [];
        }

        return $idsByOriginal;
    }

    /**
     * the IDs of the posts that the database has for each text,
     * none for a text that no post holds
     *
     * @param list<string> $originals
     *
     * @return array<array-key, list<int>> by the text
     *
     * @throws ObjectReadException
     */
    private static function storedIds(array $originals): array
    {
        if ($originals === []) {
            return [];
        }

        $database = Database::current();
        $placeholders = Database::placeholders($originals);
        $rows = $database->rows(
            'SELECT post_id, meta_value FROM %i WHERE meta_key = %s'
                . " AND meta_value IN ({$placeholders})",
            [
                $database->table('postmeta'),
                self::ORIGINAL_KEY,
                ...$originals,
            ],
        );
        $ids = array_fill_keys($originals, []);

        foreach ($rows as $row) {
            $id = ObjectIds::idFrom($row->post_id);
            $original = $row->meta_value;

            // MySQL finds a text in other cases of its letters as well,
            // which is that of another group
            if ($id !== null && is_string($original)) {
                $ids[$original][] = $id;
            }
        }

        return $ids;
    }

    /**
     * the locale of each of the posts, by its ID, in their order.
     * like Bogo, it passes over a post of another type
     * and one of a status that a search leaves out, such as `trash`
     *
     * @param list<int> $ids
     *
     * @return array<int, Locale>
     */
    private function localesById(array $ids, string|false $postType): array
    {
        $hiddenStatuses = get_post_stati(['exclude_from_search' => true]);
        $locales = [];

        foreach ($ids as $id) {
            $locale = $this->locale($id);

            if (
                $locale !== null
                && get_post_type($id) === $postType
                && !in_array(get_post_status($id), $hiddenStatuses, true)
            ) {
                $locales[$id] = $locale;
            }
        }

        return $locales;
    }

    /**
     * the locale of the post,
     * or null for one that Bogo does not show the site in
     */
    private function locale(int $id): ?Locale
    {
        $name = $this->functions->call('bogo_get_post_locale', $id);
        $isAvailable = $this->functions
            ->call('bogo_is_available_locale', $name) === true;

        return $isAvailable
            ? Locale::tryFromIdentifier($name, IdentifierStandard::WordPress)
            : null;
    }

    /**
     * the text of the group of the post: the one that the post holds,
     * or its ID where it holds none
     */
    private static function original(int $id): string
    {
        $original = get_post_meta($id, self::ORIGINAL_KEY, true);

        return is_scalar($original) && (string) $original !== ''
            ? (string) $original
            : (string) $id;
    }

    /**
     * @return \ArrayObject<string, list<int>>
     */
    private static function noIds(): \ArrayObject
    {
        return new \ArrayObject();
    }

    private function foundIdsKey(string $original): string
    {
        return "{$this->sites->currentId()} {$original}";
    }

    /**
     * the change that a hook of the metas tells of, or null for a meta
     * that groups no posts
     *
     * @param array<mixed> $arguments the ID of the meta, that of the post,
     *        or 0 where the meta of every post is deleted, and the key
     */
    private function change(array $arguments): ?TranslationChange
    {
        $key = $arguments[2] ?? null;

        if (!in_array($key, [self::ORIGINAL_KEY, self::LOCALE_KEY], true)) {
            return null;
        }

        $id = ObjectIds::idFrom($arguments[1] ?? null);

        if ($id === null) {
            return TranslationChange::ofAnyObject(ObjectType::Post);
        }

        return new TranslationChange(
            ObjectType::Post,
            (string) $id,
            fn(): array => $this->groupIds($id),
        );
    }
}
