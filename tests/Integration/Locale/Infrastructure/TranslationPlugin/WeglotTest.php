<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Weglot;
use Polunich\Zminna\Locale\Infrastructure\WordPressCoreTranslations;
use Polunich\Zminna\Locale\Infrastructure\WordPressFailureReports;
use Polunich\Zminna\Shared\Infrastructure\WordPressSites;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class WeglotTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsCurrentLanguageIsDeclared(): void
    {
        self::assertFalse(
            self::weglot(new PluginFunctionsSpy())->isActive(),
        );
        self::assertTrue(self::weglot(self::functions('en'))->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfAPageInTheOriginalLanguageToWordPress(
    ): void {
        self::assertNull(
            self::weglot(self::functions('en'))->pageLocale(),
        );
    }

    /**
     * @return iterable<string, array{mixed, string|null}>
     */
    public static function currentLanguages(): iterable
    {
        yield 'language' => ['de', 'de'];
        yield 'language and region' => ['pt-br', 'pt-BR'];
        yield 'language and script' => ['sr-latn', 'sr-Latn'];
        yield 'code of Weglot for Filipino' => ['fl', 'fil'];
        yield 'code of Weglot for Hawaiian' => ['hw', 'haw'];
        yield 'code of Weglot for Ilocano' => ['il', 'ilo'];
        yield 'code of Weglot for Central Kurdish' => ['kb', 'ckb'];
        yield 'former code of Weglot for Brazilian Portuguese' => [
            'br',
            'pt-BR',
        ];
        yield 'former code of Weglot for Cebuano' => ['cb', 'ceb'];
        yield 'former code of Weglot for Canadian French' => ['fc', 'fr-CA'];
        yield 'former code of Weglot for Hmong' => ['hm', 'hmn'];
        yield 'former code of Weglot for Serbian in Latin script' => [
            'sa',
            'sr-Latn',
        ];
        yield 'former code of Weglot for Traditional Chinese' => [
            'tw',
            'zh-TW',
        ];
        yield 'text that is no locale identifier' => [
            'not a locale',
            null,
        ];
        yield 'no text' => [null, null];
    }

    #[Test]
    #[DataProvider('currentLanguages')]
    public function givesTheLocaleOfAPageInADestinationLanguage(
        mixed $language,
        ?string $identifier,
    ): void {
        self::assertSame(
            $identifier,
            self::weglot(self::functions($language))
                ->pageLocale()
                ?->identifier(),
        );
    }

    /**
     * @return iterable<string, array{PluginFunctionsSpy}>
     */
    public static function functionsWithoutAnOriginalLanguage(): iterable
    {
        $current = [
            'weglot_get_current_language' => static fn(): string => 'de',
        ];

        yield 'undeclared function' => [new PluginFunctionsSpy($current)];
        yield 'no text' => [new PluginFunctionsSpy([
            ...$current,
            'weglot_get_original_language' => static fn(): null => null,
        ])];
    }

    /**
     * whether the page is in the original language is not known then
     */
    #[Test]
    #[DataProvider('functionsWithoutAnOriginalLanguage')]
    public function leavesTheLocaleOfAPageToWordPressWithoutAnOriginalLanguage(
        PluginFunctionsSpy $functions,
    ): void {
        self::assertNull(self::weglot($functions)->pageLocale());
    }

    #[Test]
    public function givesTheLocalesOfTheOriginalAndPublicDestinationLanguages(
    ): void {
        $locales = self::weglot(self::functions('en', [
            'de',
            ['language_to' => 'pt-br', 'public' => true],
            ['language_to' => 'fr', 'public' => false],
            ['language_to' => 'it', 'public' => 1],
            ['language_to' => 'es'],
            ['language_to' => 'hw', 'public' => true],
            ['language_to' => ['ja'], 'public' => true],
            ['public' => true],
            'not a code',
            (object) ['language_to' => 'pl', 'public' => true],
        ]))->locales();

        self::assertSame(
            [
                ['en-US', true],
                ['de', false],
                ['pt-BR', false],
                ['haw', false],
            ],
            LocaleRows::of($locales),
        );
    }

    /**
     * @return iterable<string, array{PluginFunctionsSpy}>
     */
    public static function functionsWithoutDestinations(): iterable
    {
        yield 'undeclared function' => [new PluginFunctionsSpy([
            'weglot_get_current_language' => static fn(): string => 'en',
            'weglot_get_original_language' => static fn(): string => 'en',
        ])];
        yield 'no list' => [self::functions('en', 'de')];
    }

    #[Test]
    #[DataProvider('functionsWithoutDestinations')]
    public function givesTheLocaleOfTheOriginalLanguageAloneWithoutDestinations(
        PluginFunctionsSpy $functions,
    ): void {
        self::assertSame(
            [['en-US', true]],
            LocaleRows::of(self::weglot($functions)->locales()),
        );
    }

    #[Test]
    public function preservesTheWordsOfItsFilterOnceAnotherOneTurnsThatOn(
    ): void {
        $weglot = self::weglot(new PluginFunctionsSpy());

        self::assertSame(
            'weglot_preserve_words_list',
            $weglot->preservedWordsFilter(),
        );
        self::assertSame(
            'weglot_preserve_words_enabled',
            $weglot->preservedWordsSwitch(),
        );
    }

    #[Test]
    public function preservesTheTextsBesideTheWords(): void
    {
        $reports = self::reportsOf('wp_trigger_error_run');

        $texts = self::weglot(new PluginFunctionsSpy())->textsPreservedBeside(
            ['kept', 5, ''],
            ['Tom & Jerry', 'Tom &amp; Jerry'],
        );

        self::assertSame(['Tom & Jerry', 'Tom &amp; Jerry'], $texts);
        self::assertSame([], $reports->calls);
    }

    #[Test]
    public function preservesAsManyOfTheTextsAsThePatternHolds(): void
    {
        $texts = array_map(
            static fn(int $number): string
                => sprintf('value %04d of thirty bytes ....', $number),
            range(1, 1200),
        );
        $reports = self::reportsOf('wp_trigger_error_run');

        $kept = self::textsPreservedBeside(['kept'], $texts);

        $keptCount = count($kept);
        self::assertSame(array_slice($texts, 0, $keptCount), $kept);
        self::assertLessThan(count($texts), $keptCount);
        self::assertTrue(self::compilesInThePatternOfWeglot(
            ['kept', ...$kept],
        ));
        self::assertFalse(self::compilesInThePatternOfWeglot(
            ['kept', ...$kept, $texts[$keptCount]],
        ));
        self::assertSame(
            [[
                Weglot::class . '::textsPreservedBeside',
                sprintf(
                    'Weglot keeps no more words of this page untranslated, so'
                        . ' it may translate %d of the values of its'
                        . ' tags, the longest of them. show fewer or shorter'
                        . ' values on the page.',
                    count($texts) - $keptCount,
                ),
                E_USER_NOTICE,
            ]],
            $reports->calls,
        );
    }

    /**
     * a long text at the start of a page
     * takes no room from the prices after it
     */
    #[Test]
    public function leavesOutTheLongestOfTheTexts(): void
    {
        $beyondThePattern = str_repeat('c', 54000);
        $first = str_repeat('a', 20000);
        $second = str_repeat('b', 20000);
        $short = array_map(
            static fn(int $number): string => sprintf('price %02d', $number),
            range(1, 50),
        );
        $reports = self::reportsOf('wp_trigger_error_run');

        $kept = self::textsPreservedBeside(
            ['kept'],
            [$beyondThePattern, $first, $second, ...$short],
        );

        self::assertSame([...$short, $first], $kept);
        self::assertFalse(self::compilesInThePatternOfWeglot(
            ['kept', ...$short, $first, $second],
        ));
        self::assertSame(
            'Weglot keeps no more words of this page untranslated, so it may'
                . ' translate 2 of the values of its tags, the longest of'
                . ' them. show fewer or shorter values on the page.',
            $reports->calls[0][1] ?? null,
        );
    }

    /**
     * a word of the site that is no UTF-8 fails the pattern by itself
     */
    #[Test]
    public function preservesNoTextBesideWordsThatMakeNoPattern(): void
    {
        $reports = self::reportsOf('wp_trigger_error_run');

        $kept = self::textsPreservedBeside(
            ["\xFF"],
            ['Tom & Jerry', 'Tom &amp; Jerry'],
        );

        self::assertSame([], $kept);
        self::assertSame(
            'Weglot keeps no more words of this page untranslated, so it may'
                . ' translate 2 of the values of its tags, the longest of'
                . ' them. show fewer or shorter values on the page.',
            $reports->calls[0][1] ?? null,
        );
    }

    /**
     * the texts that Weglot keeps, where it reports the others
     *
     * @param list<string> $words
     * @param list<string> $texts
     *
     * @return list<string>
     */
    private static function textsPreservedBeside(
        array $words,
        array $texts,
    ): array {
        $kept = [];
        self::triggeredErrors(
            static function () use ($words, $texts, &$kept): void {
                $kept = self::weglot(new PluginFunctionsSpy())
                    ->textsPreservedBeside($words, $texts);
            },
        );

        return $kept;
    }

    /**
     * whether PCRE compiles the pattern
     * that `preserve_words()` of Weglot 6.5.3 matches the words by
     *
     * @param list<string> $words
     */
    private static function compilesInThePatternOfWeglot(array $words): bool
    {
        $escaped = array_map(
            static fn(string $word): string => preg_quote($word, '/'),
            $words,
        );
        $pattern = '/(?<![\pL\pN_])(' . implode('|', $escaped)
            . ')(?![\pL\pN_])/u';

        return @preg_match($pattern, '') !== false;
    }

    private static function weglot(PluginFunctionsSpy $functions): Weglot
    {
        $failureReports = new WordPressFailureReports();

        return new Weglot(
            $functions,
            new WordPressCoreTranslations(
                $failureReports,
                new WordPressSites(),
            ),
            $failureReports,
        );
    }

    private static function functions(
        mixed $current,
        mixed $destinations = [],
    ): PluginFunctionsSpy {
        return new PluginFunctionsSpy([
            'weglot_get_current_language' => static fn(): mixed => $current,
            'weglot_get_original_language' => static fn(): string => 'en',
            'weglot_get_destination_languages' => static fn(): mixed
                => $destinations,
        ]);
    }
}
