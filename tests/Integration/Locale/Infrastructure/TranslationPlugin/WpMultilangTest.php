<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Code;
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
        self::assertNull(self::wpMultilang([])->pageLocaleCode());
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
            [['uk', true], ['de_DE', true]],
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
     * and the text that shows in german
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
        yield 'no translations' => [null, 'yes', ''];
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
            self::siteWithTexts($texts)->textIn(Code::from('de_DE'), '[:]'),
        );
    }

    #[Test]
    public function takesTheTextOfTheDefaultLanguageForALocaleThatTheSiteDoesNotHave(): void
    {
        self::assertSame(
            'mug',
            self::siteWithTexts(['en' => 'mug', 'de' => 'Tasse'])
                ->textIn(Code::from('fr_FR'), '[:]'),
        );
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function listsWithoutGerman(): iterable
    {
        yield 'no array' => [false];
        yield 'language that is no array' => [['de' => 'de_DE']];
    }

    #[Test]
    #[DataProvider('listsWithoutGerman')]
    public function takesTheTextOfTheDefaultLanguageWithoutTheLanguageOfTheLocale(
        mixed $languages,
    ): void {
        self::assertSame(
            'mug',
            self::siteWithTexts(['en' => 'mug', 'de' => 'Tasse'], $languages)
                ->textIn(Code::from('de_DE'), '[:]'),
        );
    }

    #[Test]
    public function leavesATextWithoutMarksAsItIs(): void
    {
        self::assertSame(
            'a mug',
            self::siteWithTexts(['en' => 'mug'])
                ->textIn(Code::from('de_DE'), 'a mug'),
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
                ->readIn(Code::from('de_DE'), ObjectType::Term, $setting),
        );
        self::assertSame(['name' => []], $setting());
    }

    /**
     * a site whose default language is english,
     * where the stored text `[:]` holds the translations
     *
     * @param mixed $texts by language
     */
    private static function siteWithTexts(
        mixed $texts,
        mixed $languages = [
            'en' => ['translation' => 'en_US'],
            'de' => ['translation' => 'de_DE'],
        ],
    ): WpMultilang {
        return self::wpMultilangOver(new PluginFunctionsSpy([
            'wpm_get_languages' => static fn(): mixed => $languages,
            'wpm_get_default_language' => static fn(): string => 'en',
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
