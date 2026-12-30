<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectTranslationPlugin;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChange;
use Polunich\Zminna\Locale\Application\ObjectTranslation\TranslationChangeListener;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\LocaleNames;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Domain\ObjectIds;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Infrastructure\Database;

/**
 * Polylang, which sets the locale of WordPress to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the languages of `pll_languages_list()`.
 *
 * a post or a term has one locale, and those that translate each other
 * are a group: a term of the taxonomy `post_translations`
 * or `term_translations`, to which each of them belongs
 *
 * @internal
 */
final readonly class Polylang implements ObjectTranslationPlugin
{
    /**
     * the types of the objects whose groups each taxonomy holds
     */
    private const TYPES_BY_TAXONOMY = [
        'post_translations' => ObjectType::Post,
        'term_translations' => ObjectType::Term,
    ];

    public function __construct(
        private PluginFunctions $functions,
        private HookCallbacks $hookCallbacks,
    ) {}

    public function isActive(): bool
    {
        return $this->functions->has('pll_languages_list');
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromNames(
            $this->functions->call(
                'pll_languages_list',
                ['fields' => 'locale'],
            ),
        );
    }

    public function translations(ObjectType $type, array $ids): array
    {
        return Database::current()->resultOf(
            fn(): array => match ($type) {
                ObjectType::Post => $this->translationsOfPosts($ids),
                ObjectType::Term => $this->translationsOfTerms($ids),
                default => [],
            },
        );
    }

    /**
     * an object joins a group or leaves it as a post gets or loses a term.
     * Polylang tells of neither beforehand,
     * and the actions name the groups that the object joined or left
     */
    public function addChangeListener(TranslationChangeListener $listener): void
    {
        $this->hookCallbacks->add(
            'set_object_terms',
            static fn(
                mixed $objectId,
                mixed $terms,
                mixed $groupIds,
                mixed $taxonomy,
                mixed $append,
                mixed $formerGroupIds,
            ) => self::tellOfChange(
                $listener,
                $objectId,
                $taxonomy,
                array_values(array_diff(
                    ObjectIds::idsFrom($groupIds),
                    ObjectIds::idsFrom($formerGroupIds),
                )),
            ),
            10,
            6,
        );
        $this->hookCallbacks->add(
            'deleted_term_relationships',
            static fn(
                mixed $objectId,
                mixed $groupIds,
                mixed $taxonomy,
            ) => self::tellOfChange(
                $listener,
                $objectId,
                $taxonomy,
                ObjectIds::idsFrom($groupIds),
            ),
            10,
            3,
        );
    }

    /**
     * Polylang reads the group of an object from the object cache,
     * so the groups of all the objects are loaded there first
     *
     * @param list<int> $ids
     *
     * @return array<int, array<int, Locale>>
     */
    private function translationsOfPosts(array $ids): array
    {
        _prime_post_caches($ids, true, false);

        return $this->localesById('pll_get_post_translations', $ids);
    }

    /**
     * the terms are loaded as the posts are
     *
     * @param list<int> $ids
     *
     * @return array<int, array<int, Locale>>
     */
    private function translationsOfTerms(array $ids): array
    {
        update_object_term_cache($ids, 'term');

        return $this->localesById('pll_get_term_translations', $ids);
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<int, Locale>> by the ID given to the function
     *         and by the ID of the object in the locale
     */
    private function localesById(string $functionName, array $ids): array
    {
        $locales = $this->localesBySlug();
        $translations = [];

        foreach ($ids as $id) {
            $idsBySlug = $this->functions->call($functionName, $id);

            foreach (is_array($idsBySlug) ? $idsBySlug : [] as $slug => $value) {
                $translatedId = ObjectIds::idFrom($value);

                if ($translatedId !== null && isset($locales[$slug])) {
                    $translations[$id][$translatedId] = $locales[$slug];
                }
            }
        }

        return $translations;
    }

    /**
     * the locale of each language, by its slug,
     * under which Polylang names the translations of an object.
     * its lists of the slugs and of the locales have one order
     *
     * @return array<array-key, Locale>
     */
    private function localesBySlug(): array
    {
        $slugs = $this->functions
            ->call('pll_languages_list', ['fields' => 'slug']);
        $names = $this->functions
            ->call('pll_languages_list', ['fields' => 'locale']);

        if (
            !is_array($slugs)
            || !is_array($names)
            || count($slugs) !== count($names)
        ) {
            return [];
        }

        $locales = [];

        foreach (LocaleNames::localesFrom($names) as $key => $locale) {
            $slug = $slugs[$key];

            if (is_string($slug)) {
                $locales[$slug] = $locale;
            }
        }

        return $locales;
    }

    /**
     * tells of the change of the groups, where they are translation groups
     *
     * @param list<int> $groupIds the `term_taxonomy_id` of each group
     */
    private static function tellOfChange(
        TranslationChangeListener $listener,
        mixed $objectId,
        mixed $taxonomy,
        array $groupIds,
    ): void {
        $id = ObjectIds::idFrom($objectId);
        $type = is_string($taxonomy)
            ? self::TYPES_BY_TAXONOMY[$taxonomy] ?? null
            : null;

        if ($id === null || $type === null || $groupIds === []) {
            return;
        }

        $listener->onTranslationsChanged(new TranslationChange(
            $type,
            (string) $id,
            static fn(): array => Database::current()->resultOf(
                static fn(): array => self::changedIds($id, $groupIds),
            ),
        ));
    }

    /**
     * the object that joined the groups or left them,
     * and the objects that are in them
     *
     * @param list<int> $groupIds
     *
     * @return list<int>
     */
    private static function changedIds(int $id, array $groupIds): array
    {
        $ids = [$id];

        foreach ($groupIds as $groupId) {
            $group = get_term_by('term_taxonomy_id', $groupId);

            if ($group instanceof \WP_Term) {
                $ids = [
                    ...$ids,
                    ...ObjectIds::idsFrom(
                        get_objects_in_term($group->term_id, $group->taxonomy),
                    ),
                ];
            }
        }

        return array_values(array_unique($ids));
    }
}
