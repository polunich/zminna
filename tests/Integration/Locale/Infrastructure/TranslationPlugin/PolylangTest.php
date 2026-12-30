<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Polylang;
use Polunich\Zminna\Shared\Application\ObjectReadException;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\ObjectTranslation\TranslationChangeListenerSpy;

final class PolylangTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsListOfLanguagesIsDeclared(): void
    {
        self::assertFalse(self::polylangOver(new PluginFunctionsSpy())->isActive());
        self::assertTrue(self::polylang(['de_DE'])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::polylang(['de_DE'])->pageLocale());
    }

    #[Test]
    public function givesItsLocalesAsOnesThatWordPressTranslates(): void
    {
        $functions = new PluginFunctionsSpy([
            'pll_languages_list' => static fn(): array => [
                'uk',
                '',
                5,
                'de_DE',
            ],
        ]);

        $locales = self::polylangOver($functions)->locales();

        self::assertSame(
            [['uk', true], ['de-DE', true]],
            LocaleRows::of($locales),
        );
        self::assertSame(
            [['pll_languages_list', [['fields' => 'locale']]]],
            $functions->calls,
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsListIsNoArray(): void
    {
        self::assertNull(self::polylang(false)->locales());
    }

    /**
     * @return iterable<string, array{ObjectType, string}>
     */
    public static function translatedTypes(): iterable
    {
        yield 'post' => [ObjectType::Post, 'pll_get_post_translations'];
        yield 'term' => [ObjectType::Term, 'pll_get_term_translations'];
    }

    /**
     * a language that the site no longer has and a value that is no ID
     * name no translation
     */
    #[Test]
    #[DataProvider('translatedTypes')]
    public function givesTheTranslationsOfAnObjectWithTheirLocales(
        ObjectType $type,
        string $functionName,
    ): void {
        $polylang = self::polylangWithTranslations($functionName, [
            5 => [
                'en' => 5,
                'de' => '50',
                'pt' => 51,
                'fr' => 500,
                'uk' => 'x',
            ],
            6 => [],
        ]);

        self::assertSame(
            [5 => [5 => 'en-US', 50 => 'de-DE', 51 => 'pt-PT-ao1990']],
            TranslationRows::of($polylang->translations($type, [5, 6])),
        );
    }

    /**
     * two languages of Polylang may share a locale:
     * their slugs alone must differ
     */
    #[Test]
    public function givesTheTranslationsInTwoLanguagesOfOneLocale(): void
    {
        $functions = new PluginFunctionsSpy([
            'pll_languages_list' => static fn(array $arguments): array
                => $arguments['fields'] === 'slug'
                    ? ['en', 'us']
                    : ['en_US', 'en_US'],
            'pll_get_post_translations' => static fn(): array
                => ['en' => 5, 'us' => 50],
        ]);

        self::assertSame(
            [5 => [5 => 'en-US', 50 => 'en-US']],
            TranslationRows::of(
                self::polylangOver($functions)
                    ->translations(ObjectType::Post, [5]),
            ),
        );
    }

    #[Test]
    public function translatesNoCommentAndNoUser(): void
    {
        $polylang = self::polylang([]);

        self::assertSame([], $polylang->translations(ObjectType::Comment, [5]));
        self::assertSame([], $polylang->translations(ObjectType::User, [5]));
    }

    /**
     * the languages and their locales come in two lists of one order
     */
    #[Test]
    public function givesNoTranslationsWhereItsListsOfLanguagesDiffer(): void
    {
        $functions = new PluginFunctionsSpy([
            'pll_languages_list' => static fn(array $arguments): array
                => $arguments['fields'] === 'slug' ? ['en', 'de'] : ['en_US'],
            'pll_get_post_translations' => static fn(): array
                => ['en' => 5, 'de' => 50],
        ]);

        self::assertSame(
            [],
            self::polylangOver($functions)->translations(ObjectType::Post, [5]),
        );
    }

    #[Test]
    public function givesNoTranslationInALanguageWithoutALocale(): void
    {
        $functions = new PluginFunctionsSpy([
            'pll_languages_list' => static fn(array $arguments): array
                => $arguments['fields'] === 'slug'
                    ? ['en', 'xx', 5]
                    : ['en_US', '', 'de_DE'],
            'pll_get_post_translations' => static fn(): array
                => ['en' => 5, 'xx' => 50, 5 => 500],
        ]);

        self::assertSame(
            [5 => [5 => 'en-US']],
            TranslationRows::of(
                self::polylangOver($functions)
                    ->translations(ObjectType::Post, [5]),
            ),
        );
    }

    /**
     * the slugs and the locales of its languages,
     * and the translations of a post by the slugs
     *
     * @return iterable<string, array{mixed, mixed, mixed}>
     */
    public static function missingLists(): iterable
    {
        yield 'slugs' => [false, ['en_US'], ['en' => 5]];
        yield 'locales' => [['en'], false, ['en' => 5]];
        yield 'translations' => [['en'], ['en_US'], false];
    }

    #[Test]
    #[DataProvider('missingLists')]
    public function givesNoTranslationsWhereAListIsNoArray(
        mixed $slugs,
        mixed $locales,
        mixed $translations,
    ): void {
        $functions = new PluginFunctionsSpy([
            'pll_languages_list' => static fn(array $arguments): mixed
                => $arguments['fields'] === 'slug' ? $slugs : $locales,
            'pll_get_post_translations' => static fn(): mixed => $translations,
        ]);

        self::assertSame(
            [],
            self::polylangOver($functions)->translations(ObjectType::Post, [5]),
        );
    }

    /**
     * Polylang reads the group of each post on its own
     * where the object cache does not hold it
     */
    #[Test]
    #[DataProvider('translatedTypes')]
    public function loadsTheGroupsOfAllObjectsAtOnce(
        ObjectType $type,
        string $functionName,
    ): void {
        self::registerGroups();
        $taxonomy = "{$type->value}_translations";
        $polylang = self::polylangOver(new PluginFunctionsSpy([
            'pll_languages_list' => static fn(array $arguments): array
                => $arguments['fields'] === 'slug' ? ['en'] : ['en_US'],
            $functionName => static function (int $id) use ($taxonomy): array {
                if (get_object_term_cache($id, $taxonomy) === false) {
                    wp_get_object_terms($id, $taxonomy);
                }

                return ['en' => $id];
            },
        ]));
        $few = self::createObjects($type, 2);
        $many = self::createObjects($type, 5);

        self::assertSame(
            self::queryCount(
                static fn() => $polylang->translations($type, $few),
            ),
            self::queryCount(
                static fn() => $polylang->translations($type, $many),
            ),
        );
    }

    /**
     * @return iterable<string, array{ObjectType}>
     */
    public static function groupedTypes(): iterable
    {
        yield 'post' => [ObjectType::Post];
        yield 'term' => [ObjectType::Term];
    }

    #[Test]
    #[DataProvider('groupedTypes')]
    public function tellsOfTheObjectThatJoinsAGroupAndOfThoseInIt(
        ObjectType $type,
    ): void {
        self::registerGroups();
        $taxonomy = "{$type->value}_translations";
        [$id, $newId] = self::createObjects($type, 2);
        wp_set_object_terms($id, 'pll_1', $taxonomy);
        $listener = TranslationChangeListenerSpy::on(self::polylang([]));

        wp_set_object_terms($newId, 'pll_1', $taxonomy);

        self::assertSame(
            [['changed', $type->value, [$id, $newId]]],
            $listener->rows,
        );
    }

    #[Test]
    #[DataProvider('groupedTypes')]
    public function tellsOfTheObjectThatLeavesAGroupAndOfThoseLeftInIt(
        ObjectType $type,
    ): void {
        self::registerGroups();
        $taxonomy = "{$type->value}_translations";
        [$id, $formerId] = self::createObjects($type, 2);
        wp_set_object_terms($id, 'pll_1', $taxonomy);
        wp_set_object_terms($formerId, 'pll_1', $taxonomy);
        $listener = TranslationChangeListenerSpy::on(self::polylang([]));

        wp_set_object_terms($formerId, [], $taxonomy);

        self::assertSame(
            [['changed', $type->value, [$id, $formerId]]],
            $listener->rows,
        );
    }

    #[Test]
    public function tellsOfNoObjectWhereNoGroupChanges(): void
    {
        self::registerGroups();
        [$id] = self::createObjects(ObjectType::Post, 1);
        wp_set_object_terms($id, 'pll_1', 'post_translations');
        $listener = TranslationChangeListenerSpy::on(self::polylang([]));

        wp_set_object_terms($id, 'pll_1', 'post_translations');
        wp_set_object_terms($id, 'mugs', 'post_tag');

        self::assertSame([], $listener->rows);
    }

    /**
     * code may fire the action of WordPress by itself:
     * the ID of the object and the taxonomy
     *
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function wrongDetails(): iterable
    {
        yield 'no ID' => ['x', 'post_translations'];
        yield 'taxonomy that is no text' => [5, ['post_translations']];
    }

    #[Test]
    #[DataProvider('wrongDetails')]
    public function tellsOfNoObjectWhereTheActionNamesNone(
        mixed $id,
        mixed $taxonomy,
    ): void {
        $listener = TranslationChangeListenerSpy::on(self::polylang([]));

        do_action('deleted_term_relationships', $id, [1], $taxonomy);

        self::assertSame([], $listener->rows);
    }

    #[Test]
    public function tellsOfTheObjectAloneWhereItsFormerGroupIsGone(): void
    {
        self::registerGroups();
        $listener = TranslationChangeListenerSpy::on(self::polylang([]));

        do_action('deleted_term_relationships', 5, [98], 'post_translations');

        self::assertSame([['changed', 'post', [5]]], $listener->rows);
    }

    /**
     * other code may change an object within the change of another one
     */
    #[Test]
    public function tellsTheChangesOfTwoObjectsApart(): void
    {
        $listener = TranslationChangeListenerSpy::on(self::polylang([]));

        do_action('deleted_term_relationships', 5, [98], 'post_translations');
        do_action('deleted_term_relationships', 6, [98], 'post_translations');

        self::assertNotSame(
            $listener->changes[0]->key,
            $listener->changes[1]->key,
        );
    }

    /**
     * an object whose group is not read looks as one without translations
     */
    #[Test]
    #[DataProvider('translatedTypes')]
    public function tellsThatTheDatabaseFailedToGiveAGroup(
        ObjectType $type,
        string $functionName,
    ): void {
        self::registerGroups();
        $ids = self::createObjects($type, 1);
        $polylang = self::polylangWithTranslations(
            $functionName,
            [$ids[0] => []],
        );
        wp_cache_flush();

        $this->expectException(ObjectReadException::class);

        self::withBrokenQueries(
            'term_relationships',
            static fn() => $polylang->translations($type, $ids),
        );
    }

    #[Test]
    public function tellsThatTheDatabaseFailedToGiveTheObjectsOfAChange(): void
    {
        self::registerGroups();
        [$id] = self::createObjects(ObjectType::Post, 1);
        TranslationChangeListenerSpy::on(self::polylang([]));

        $this->expectException(ObjectReadException::class);

        self::withBrokenQueries(
            'SELECT tr.object_id',
            static fn() => wp_set_object_terms($id, 'pll_1', 'post_translations'),
        );
    }

    /**
     * the taxonomies by which Polylang groups the posts and the terms
     */
    private static function registerGroups(): void
    {
        register_taxonomy('post_translations', 'post');
        register_taxonomy('term_translations', 'term');
    }

    /**
     * @return non-empty-list<int>
     */
    private static function createObjects(ObjectType $type, int $count): array
    {
        $factory = $type === ObjectType::Post
            ? self::factory()->post
            : self::factory()->tag;

        $ids = array_values($factory->create_many($count));
        self::assertNotEmpty($ids);

        return $ids;
    }

    /**
     * `pt_PT_ao90` is the name of `pt-PT-ao1990` in WordPress
     *
     * @param array<int, array<string, mixed>> $translations
     *        the answers of the function, by the ID that it is asked for
     */
    private static function polylangWithTranslations(
        string $functionName,
        array $translations,
    ): Polylang {
        return self::polylangOver(new PluginFunctionsSpy([
            'pll_languages_list' => static fn(array $arguments): array
                => $arguments['fields'] === 'slug'
                    ? ['en', 'de', 'pt', 'uk']
                    : ['en_US', 'de_DE', 'pt_PT_ao90', 'uk'],
            $functionName => static fn(int $id): array
                => $translations[$id],
        ]));
    }

    private static function polylang(mixed $locales): Polylang
    {
        return self::polylangOver(new PluginFunctionsSpy([
            'pll_languages_list' => static fn(): mixed => $locales,
        ]));
    }

    private static function polylangOver(PluginFunctionsSpy $functions): Polylang
    {
        return new Polylang($functions, new GuardedHookCallbacks());
    }
}
