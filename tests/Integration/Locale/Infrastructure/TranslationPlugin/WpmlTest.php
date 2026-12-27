<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\Wpml;
use Polunich\Zminna\Tests\Integration\ActionSpy;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WpmlTest extends WordPressTestCase
{
    #[Test]
    public function isActiveWhereItsCurrentLanguageIsAnswered(): void
    {
        self::assertFalse((new Wpml())->isActive());

        add_filter('wpml_current_language', static fn(): string => 'de');

        self::assertTrue((new Wpml())->isActive());
    }

    /**
     * with `skip_missing` at 0, WPML lists a language
     * even where the page has no translation in it
     */
    #[Test]
    public function givesTheDefaultLocaleOfTheCurrentLanguage(): void
    {
        $arguments = self::answer('de', self::languages());

        self::assertSame('de_DE', (new Wpml())->pageLocaleCode()?->text());
        self::assertSame([[['skip_missing' => 0]]], $arguments->calls);
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function unknownLanguages(): iterable
    {
        yield 'code outside the list' => ['fr', self::languages()];
        yield 'no code' => [null, self::languages()];
        yield 'code that is no text' => [
            5,
            [5 => ['language_code' => '5', 'default_locale' => 'de_DE']],
        ];
        yield 'no list' => ['de', null];
        yield 'language without a locale' => [
            'de',
            ['de' => ['language_code' => 'de', 'default_locale' => '']],
        ];
        yield 'language that is no array' => ['de', ['de' => 'de_DE']];
    }

    #[Test]
    #[DataProvider('unknownLanguages')]
    public function leavesTheLocaleOfThePageToWordPressWithoutALocale(
        mixed $current,
        mixed $languages,
    ): void {
        self::answer($current, $languages);

        self::assertNull((new Wpml())->pageLocaleCode());
    }

    #[Test]
    public function givesTheDefaultLocalesOfItsActiveLanguages(): void
    {
        self::answer('de', self::languages());

        self::assertSame(
            [['en_US', true], ['de_DE', true]],
            LocaleRows::of((new Wpml())->locales()),
        );
    }

    #[Test]
    public function givesNoLocalesWithoutAList(): void
    {
        self::answer('de', null);

        self::assertNull((new Wpml())->locales());
    }

    /**
     * @return array<string, mixed>
     */
    private static function languages(): array
    {
        return [
            'en-us' => [
                'language_code' => 'en-us',
                'default_locale' => 'en_US',
            ],
            'de' => ['language_code' => 'de', 'default_locale' => 'de_DE'],
            'xx' => ['language_code' => 'xx'],
        ];
    }

    /**
     * answers the filters of WPML with the current language
     * and the active ones,
     * and records the arguments of `wpml_active_languages`
     */
    private static function answer(
        mixed $current,
        mixed $languages,
    ): ActionSpy {
        $arguments = new ActionSpy();
        add_filter('wpml_current_language', static fn(): mixed => $current);
        add_filter(
            'wpml_active_languages',
            static function (mixed $empty, mixed $given) use (
                $languages,
                $arguments,
            ): mixed {
                $arguments->record($given);

                return $languages;
            },
            10,
            2,
        );

        return $arguments;
    }
}
