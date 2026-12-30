<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\TranslationPlugin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\TranslationPlugin\WpGlobus;
use Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction\PluginFunctionsSpy;

final class WpGlobusTest extends TestCase
{
    #[Test]
    public function isActiveWhereItsConfigurationIsDeclared(): void
    {
        self::assertFalse((new WpGlobus(new PluginFunctionsSpy()))->isActive());
        self::assertTrue(self::wpGlobus(null)->isActive());
    }

    #[Test]
    public function leavesTheLocaleOfThePageToWordPress(): void
    {
        self::assertNull(self::wpGlobus(null)->pageLocale());
    }

    #[Test]
    public function givesTheLocalesOfItsEnabledLanguages(): void
    {
        $config = new \stdClass();
        $config->enabled_languages = ['uk', 'de'];
        $config->enabled_locale = ['uk', 'de_DE'];

        self::assertSame(
            [['uk', true], ['de-DE', true]],
            LocaleRows::of(self::wpGlobus($config)->locales()),
        );
    }

    #[Test]
    public function givesNoLocalesWithoutAConfigurationOfThem(): void
    {
        self::assertNull(self::wpGlobus(null)->locales());
        self::assertNull(self::wpGlobus(new \stdClass())->locales());
    }

    /**
     * for the empty language, WPGlobus takes the text of its default one
     *
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'enabled locale' => ['de_DE', 'de'];
        yield 'the same locale with an extension' => ['de-DE-u-nu-latn', 'de'];
        yield 'locale that the site does not have' => ['fr_FR', ''];
    }

    #[Test]
    #[DataProvider('languages')]
    public function takesTheTextOfTheLocaleOutOfAStoredOne(
        string $locale,
        string $language,
    ): void {
        $functions = self::functionsOfTexts(
            static fn(string $text, string $language): string
                => "{$text} in {$language}",
        );

        self::assertSame(
            "a in {$language}",
            (new WpGlobus($functions))->textIn(
                Locale::fromIdentifier($locale),
                'a',
            ),
        );
    }

    /**
     * the built-in list of WPGlobus has a language of the locale,
     * and the site adds another one under a code of its own
     */
    #[Test]
    public function takesTheTextOfTheLastLanguageOfSeveralInOneLocale(): void
    {
        $functions = self::functionsOfTexts(
            static fn(string $text, string $language): string
                => "{$text} in {$language}",
            ['de' => 'de_DE', 'en' => 'en_US', 'ger' => 'de_DE'],
        );

        self::assertSame(
            'a in ger',
            (new WpGlobus($functions))->textIn(
                Locale::fromIdentifier('de-DE'),
                'a',
            ),
        );
    }

    #[Test]
    public function takesTheTextOfTheDefaultLanguageWithoutAListOfLocales(): void
    {
        $functions = self::functionsOfTexts(
            static fn(string $text, string $language): string
                => "{$text} in {$language}",
            'de_DE',
        );

        self::assertSame(
            'a in ',
            (new WpGlobus($functions))->textIn(
                Locale::fromIdentifier('de-DE'),
                'a',
            ),
        );
    }

    #[Test]
    public function leavesATextAsItIsWhereWpGlobusGivesNone(): void
    {
        $functions = self::functionsOfTexts(static fn(): bool => false);

        self::assertSame(
            'a',
            (new WpGlobus($functions))->textIn(
                Locale::fromIdentifier('de-DE'),
                'a',
            ),
        );
    }

    /**
     * @param mixed $locales those of the site, by language
     */
    private static function functionsOfTexts(
        \Closure $filter,
        mixed $locales = ['en' => 'en_US', 'de' => 'de_DE'],
    ): PluginFunctionsSpy {
        return new PluginFunctionsSpy([
            'WPGlobus::Config'
                => static fn(): object => (object) ['locale' => $locales],
            'WPGlobus_Core::text_filter' => $filter,
        ]);
    }

    private static function wpGlobus(?object $config): WpGlobus
    {
        return new WpGlobus(new PluginFunctionsSpy([
            'WPGlobus::Config' => static fn(): ?object => $config,
        ]));
    }
}
