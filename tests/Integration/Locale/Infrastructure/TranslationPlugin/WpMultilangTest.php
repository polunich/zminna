<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpMultilang;
use Polunich\Zminna\Shared\Domain\ObjectType;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedHookCallbacks;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class WpMultilangTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsListOfLanguagesIsDeclared(): void
    {
        self::assertFalse(
            self::wpMultilangOver(new PluginFunctionsSpy())->isActive(),
        );
        self::assertTrue(self::wpMultilang([])->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::wpMultilang([])->pageLocale());
    }

    /**
     * the `translation` of a language is the locale
     * that WP Multilang sets in WordPress;
     * its `locale` is the value of the attribute `lang`
     */
    #[Test]
    public function givesTheTranslationsOfItsLanguages(): void
    {
        $locales = self::wpMultilang([
            'uk' => ['translation' => 'uk', 'locale' => 'uk'],
            'de' => ['translation' => 'de_DE', 'locale' => 'de-DE'],
            'xx' => ['translation' => '', 'locale' => 'xx'],
            'yy' => 'no language',
        ])->locales();

        self::assertSame(
            [['uk', true], ['de-DE', true]],
            LocaleRows::of($locales),
        );
    }

    #[Test]
    public function givesNoLocalesWhereItsListIsNoArray(): void
    {
        self::assertNull(self::wpMultilang('uk')->locales());
    }

    /**
     * the translations that a stored text holds, by language,
     * whether the site shows a text without a translation,
     * and the text that shows in German
     *
     * @return iterable<string, array{mixed, string, string}>
     */
    public static function storedTexts(): iterable
    {
        $texts = ['en' => 'mug', 'de' => 'Tasse'];

        yield 'translation' => [$texts, 'yes', 'Tasse'];
        yield 'empty translation' => [['de' => ''] + $texts, 'yes', 'mug'];
        yield 'no translation' => [['en' => 'mug'], 'yes', 'mug'];
        yield 'no translation where the site shows none' => [
            ['en' => 'mug'],
            'no',
            '',
        ];
        yield 'neither translation nor original' => [['uk' => 'a'], 'yes', ''];
        yield 'translation that is no text' => [
            ['de' => ['Tasse']] + $texts,
            'yes',
            'mug',
        ];
        yield 'translations that are no array' => [
            (object) $texts,
            'yes',
            '',
        ];
    }

    #[Test]
    #[DataProvider('storedTexts')]
    public function takesTheTextOfTheLocaleOutOfAStoredOne(
        mixed $texts,
        string $showsUntranslated,
        string $text,
    ): void {
        update_option('wpm_show_untranslated_strings', $showsUntranslated);

        self::assertSame(
            $text,
            self::siteWithTexts($texts)->textIn(
                Locale::fromIdentifier('de-DE'),
                '[:]',
            ),
        );
    }

    #[Test]
    public function takesTheTextOfALanguageForItsLocaleWithAnExtension(): void
    {
        self::assertSame(
            'Tasse',
            self::siteWithTexts(['en' => 'mug', 'de' => 'Tasse'])
                ->textIn(Locale::fromIdentifier('de-DE-u-nu-latn'), '[:]'),
        );
    }

    /**
     * PHP turns the key `1` of an array into an integer
     */
    #[Test]
    public function takesTheTextOfALanguageWhoseCodeIsInDigits(): void
    {
        self::assertSame(
            'Tasse',
            self::siteWithTexts(
                ['en' => 'mug', '1' => 'Tasse'],
                ['1' => ['translation' => 'de_DE']],
            )->textIn(Locale::fromIdentifier('de-DE'), '[:]'),
        );
    }

    #[Test]
    public function takesTheTextOfTheDefaultLanguageForALocaleThatTheSiteDoesNotHave(): void
    {
        self::assertSame(
            'mug',
            self::siteWithTexts(['en' => 'mug', 'de' => 'Tasse'])
                ->textIn(Locale::fromIdentifier('fr-FR'), '[:]'),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function listsWithoutGerman(): iterable
    {
        $german = ['translation' => 'de_DE'];

        yield 'no array' => [(object) ['de' => $german]];
        yield 'language that is no array' => [['de' => (object) $german]];
    }

    #[Test]
    #[DataProvider('listsWithoutGerman')]
    public function takesTheTextOfTheDefaultLanguageWithoutTheLanguageOfTheLocale(
        mixed $languages,
    ): void {
        self::assertSame(
            'mug',
            self::siteWithTexts(['en' => 'mug', 'de' => 'Tasse'], $languages)
                ->textIn(Locale::fromIdentifier('de-DE'), '[:]'),
        );
    }

    #[Test]
    public function takesNoTextWhereTheDefaultLanguageIsNoText(): void
    {
        $wpMultilang = self::siteWithTexts(
            ['en' => 'mug', 'de' => 'Tasse'],
            defaultLanguage: ['en'],
        );

        self::assertSame(
            '',
            $wpMultilang->textIn(Locale::fromIdentifier('fr-FR'), '[:]'),
        );
    }

    #[Test]
    public function leavesATextWithoutMarksAsItIs(): void
    {
        self::assertSame(
            'a mug',
            self::siteWithTexts(['en' => 'mug'])
                ->textIn(Locale::fromIdentifier('de-DE'), 'a mug'),
        );
    }

    /**
     * the filters that WP Multilang asks for what it translates
     *
     * @return iterable<string, array{string}>
     */
    public static function settings(): iterable
    {
        yield 'taxonomies' => ['wpm_taxonomies_config'];
        yield 'post types' => ['wpm_posts_config'];
        yield 'meta keys of posts' => ['wpm_post_fields_config'];
        yield 'meta keys of terms' => ['wpm_term_fields_config'];
        yield 'meta keys of comments' => ['wpm_comment_fields_config'];
        yield 'meta keys of users' => ['wpm_user_fields_config'];
    }

    #[Test]
    #[DataProvider('settings')]
    public function hasNothingTranslatedWhileAnObjectIsRead(
        string $filterName,
    ): void {
        $setting = static fn(): mixed
            => apply_filters($filterName, ['name' => []]);
        $wpMultilang = self::wpMultilang([]);
        $wpMultilang->addHooks();

        self::assertSame(
            [],
            $wpMultilang
                ->readIn(
                    Locale::fromIdentifier('de-DE'),
                    ObjectType::Term,
                    $setting,
                ),
        );
        self::assertSame(['name' => []], $setting());
    }

    /**
     * a site where the stored text `[:]` holds the translations
     *
     * @param mixed $texts by language
     */
    private static function siteWithTexts(
        mixed $texts,
        mixed $languages = [
            'en' => ['translation' => 'en_US'],
            'de' => ['translation' => 'de_DE'],
        ],
        mixed $defaultLanguage = 'en',
    ): WpMultilang {
        return self::wpMultilangOver(new PluginFunctionsSpy([
            'wpm_get_languages' => static fn(): mixed => $languages,
            'wpm_get_default_language' => static fn(): mixed
                => $defaultLanguage,
            'wpm_is_ml_string' => static fn(string $text): bool
                => $text === '[:]',
            'wpm_string_to_ml_array' => static fn(): mixed => $texts,
        ]));
    }

    private static function wpMultilang(mixed $languages): WpMultilang
    {
        return self::wpMultilangOver(new PluginFunctionsSpy([
            'wpm_get_languages' => static fn(): mixed => $languages,
        ]));
    }

    private static function wpMultilangOver(
        PluginFunctionsSpy $functions,
    ): WpMultilang {
        return new WpMultilang($functions, new GuardedHookCallbacks());
    }
}
