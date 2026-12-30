<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\WordPressCoreTranslations;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressCoreTranslationsTest extends WordPressTestCase
{
    private const NO_LOCALE_MESSAGE = 'WordPress gives "de DE" as its'
        . ' locale, which is no name of a locale, so values show as in the'
        . ' locale en-US. the name of a locale is a language, with a script,'
        . ' a region and variants after it where it has them, each after'
        . ' "_", such as "uk" or "de_DE". check the language of the site and'
        . ' the plugins that filter the locale.';

    /**
     * `ao90` is the spelling that WordPress has for the variant `ao1990`
     */
    #[Test]
    public function givesTheLocaleThatWordPressDeterminesAtTheMoment(): void
    {
        $coreTranslations = self::coreTranslations();
        $before = $coreTranslations->determinedLocale()->identifier();
        add_filter('determine_locale', static fn(): string => 'pt_PT_ao90');

        self::assertSame('en-US', $before);
        self::assertSame(
            'pt-PT-ao1990',
            $coreTranslations->determinedLocale()->identifier(),
        );
    }

    #[Test]
    public function givesTheLocaleOfTheTranslationsWithoutAFilter(): void
    {
        $filters = ['pre_determine_locale', 'locale', 'determine_locale'];
        $applied = [];

        foreach ($filters as $filter) {
            add_filter(
                $filter,
                static function () use ($filter, &$applied): string {
                    $applied[] = $filter;

                    return 'de_DE';
                },
            );
        }

        $identifier = self::coreTranslations()
            ->translationLocale()
            ->identifier();

        self::assertSame(['en-US', []], [$identifier, $applied]);
    }

    #[Test]
    public function givesTheLocaleOfTheTranslationsOfASwitch(): void
    {
        $coreTranslations = self::coreTranslations();
        $identifiers = [];

        try {
            $coreTranslations->switchLocale(Locale::fromIdentifier('de-DE'));
            $identifiers[]
                = $coreTranslations->translationLocale()->identifier();
            $coreTranslations->restoreLocale();
            $identifiers[]
                = $coreTranslations->translationLocale()->identifier();
        } finally {
            restore_current_locale();
        }

        self::assertSame(['de-DE', 'en-US'], $identifiers);
    }

    #[Test]
    public function givesTheLocaleOfTheSite(): void
    {
        add_filter('locale', static fn(): string => 'de_DE');

        self::assertSame(
            'de-DE',
            self::coreTranslations()->configuredLocale()->identifier(),
        );
    }

    /**
     * a user reads the dashboard in the locale of the profile,
     * and a page may be built in another locale
     */
    #[Test]
    public function givesTheLocaleOfTheSiteDuringARequestInAnother(): void
    {
        add_filter('determine_locale', static fn(): string => 'de_DE');

        self::assertSame(
            'en-US',
            self::coreTranslations()->configuredLocale()->identifier(),
        );
    }

    /**
     * the option `WPLANG` of the other site and that of the network,
     * null where there is none, and the locale that they give
     *
     * @return iterable<string, array{string|null, string|null, string}>
     */
    public static function settingsOfAnotherSite(): iterable
    {
        yield 'locale of the site' => ['de_DE', '', 'de-DE'];
        yield 'locale of the network' => [null, 'de_DE', 'de-DE'];
        yield 'built-in locale of the site' => ['', 'de_DE', 'en-US'];
        yield 'built-in locale of the network' => [null, '', 'en-US'];
        yield 'no option' => [null, null, 'en-US'];
    }

    /**
     * `get_locale()` keeps the locale of the site that serves the request,
     * and a plugin of that site filters it.
     * the test data of WordPress holds the language files of `de_DE`,
     * without which WordPress would save no such name
     */
    #[Test]
    #[DataProvider('settingsOfAnotherSite')]
    public function givesTheLocaleInTheSettingsOfAnotherSiteOfTheNetwork(
        ?string $ofTheSite,
        ?string $ofTheNetwork,
        string $identifier,
    ): void {
        self::skipWithoutNetwork();
        $siteId = self::factory()->blog->create();
        self::setLocaleOfTheNetwork($ofTheNetwork);
        add_filter('locale', static fn(): string => 'fr_FR');
        $coreTranslations = self::coreTranslations();
        $identifiers = [$coreTranslations->configuredLocale()->identifier()];
        switch_to_blog($siteId);
        self::setLocaleOfTheCurrentSite($ofTheSite);

        $identifiers[] = $coreTranslations->configuredLocale()->identifier();

        self::assertSame(['fr-FR', $identifier], $identifiers);
    }

    /**
     * `en-US` comes first and once, as WordPress offers it with no file
     */
    #[Test]
    public function givesTheInstalledLocales(): void
    {
        add_filter(
            'get_available_languages',
            static fn(): array => ['uk', 'en_US', 'uk'],
        );

        self::assertSame(['en-US', 'uk'], self::installedLocales());
    }

    /**
     * WordPress names a language pack as its files are named,
     * so two packs may name one locale
     */
    #[Test]
    public function givesALocaleOnceThatTwoLanguagePacksName(): void
    {
        add_filter(
            'get_available_languages',
            static fn(): array => ['de_DE', 'DE_de'],
        );

        self::assertSame(['en-US', 'de-DE'], self::installedLocales());
    }

    #[Test]
    public function readsTheNameOfALanguagePackAsWordPressWritesIt(): void
    {
        add_filter(
            'get_available_languages',
            static fn(): array => ['pt_PT_ao90', 'de_DE_formal'],
        );

        self::assertSame(
            ['en-US', 'pt-PT-ao1990', 'de-DE-formal'],
            self::installedLocales(),
        );
    }

    #[Test]
    public function leavesOutALanguagePackWhoseNameNamesNoLocale(): void
    {
        add_filter(
            'get_available_languages',
            static fn(): array => ['uk', 'not a locale', 'de_DE'],
        );

        self::assertSame(
            ['en-US', 'uk', 'de-DE'],
            self::installedLocales(),
        );
    }

    /**
     * the test data of WordPress holds the language files of `de_DE`,
     * so the test site has that locale installed and `uk` not
     */
    #[Test]
    public function switchesToAnInstalledLocaleAndRestoresTheLocale(): void
    {
        $coreTranslations = self::coreTranslations();
        $german = Locale::fromIdentifier('de-DE');
        $steps = [];

        try {
            $steps[] = $coreTranslations->switchLocale($german);
            $steps[] = $coreTranslations->determinedLocale()->identifier();
            $steps[] = $coreTranslations->switchLocale($german);
            $steps[] = $coreTranslations->switchLocale(
                Locale::fromIdentifier('uk'),
            );
            $coreTranslations->restoreLocale();
            $steps[] = $coreTranslations->determinedLocale()->identifier();
        } finally {
            restore_current_locale();
        }

        self::assertSame([true, 'de-DE', false, false, 'en-US'], $steps);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languagePacksOfALocale(): iterable
    {
        yield 'a name in another case' => ['DE_de', 'de-DE'];
        yield 'a name that WordPress writes in its own way' => [
            'pt_PT_ao90',
            'pt-PT-ao1990',
        ];
        yield 'a locale with an extension' => ['de_DE', 'de-DE-u-nu-latn'];
    }

    /**
     * WordPress switches to a locale by the name of its language pack,
     * which may differ from the identifier of the locale.
     * the locale switcher lists the language packs when it is made
     */
    #[Test]
    #[DataProvider('languagePacksOfALocale')]
    public function switchesToTheLanguagePackWhoseNameNamesTheLocale(
        string $languagePack,
        string $identifier,
    ): void {
        $switcher = $GLOBALS['wp_locale_switcher'];
        add_filter(
            'get_available_languages',
            static fn(): array => [$languagePack],
        );
        $switcherOfThePack = new \WP_Locale_Switcher();
        $switcherOfThePack->init();
        $GLOBALS['wp_locale_switcher'] = $switcherOfThePack;
        $coreTranslations = self::coreTranslations();
        $steps = [];

        try {
            $steps[] = $coreTranslations->switchLocale(
                Locale::fromIdentifier($identifier),
            );
            $steps[] = determine_locale();
        } finally {
            restore_current_locale();
            $GLOBALS['wp_locale_switcher'] = $switcher;
        }

        self::assertSame([true, $languagePack], $steps);
    }

    /**
     * WordPress builds a mail in the locale of its reader,
     * and a preview of a tag inside it leaves that locale in place
     */
    #[Test]
    public function restoresTheLocaleOfTheSwitchAroundItsOwn(): void
    {
        $coreTranslations = self::coreTranslations();
        $identifiers = [];

        try {
            switch_to_locale('de_DE');
            $coreTranslations->switchLocale(Locale::fromIdentifier('en-US'));
            $identifiers[]
                = $coreTranslations->determinedLocale()->identifier();
            $coreTranslations->restoreLocale();
            $identifiers[]
                = $coreTranslations->determinedLocale()->identifier();
        } finally {
            restore_current_locale();
        }

        self::assertSame(['en-US', 'de-DE'], $identifiers);
    }

    /**
     * the filter through which a site may name its locale by any text,
     * with the read of the locale and the method that reports it
     *
     * @return iterable<string, array{
     *     string,
     *     \Closure(WordPressCoreTranslations): Locale,
     *     string,
     * }>
     */
    public static function filtersOfALocale(): iterable
    {
        yield 'the locale that WordPress determines' => [
            'determine_locale',
            static fn(WordPressCoreTranslations $coreTranslations): Locale
                => $coreTranslations->determinedLocale(),
            WordPressCoreTranslations::class . '::determinedLocale',
        ];
        yield 'the locale of the site' => [
            'locale',
            static fn(WordPressCoreTranslations $coreTranslations): Locale
                => $coreTranslations->configuredLocale(),
            WordPressCoreTranslations::class . '::configuredLocale',
        ];
    }

    /**
     * @param \Closure(WordPressCoreTranslations): Locale $read
     */
    #[Test]
    #[DataProvider('filtersOfALocale')]
    public function readsANameThatNamesNoLocaleAsEnUsAndReportsItOnce(
        string $filter,
        \Closure $read,
        string $reportingMethod,
    ): void {
        add_filter($filter, static fn(): string => 'de DE');
        $coreTranslations = self::coreTranslations();
        $reports = self::reportsOf('wp_trigger_error_run');
        $identifiers = [];

        self::triggeredErrors(
            static function () use (
                $coreTranslations,
                $read,
                &$identifiers,
            ): void {
                $identifiers[] = $read($coreTranslations)->identifier();
                $identifiers[] = $read($coreTranslations)->identifier();
            },
        );

        self::assertSame(['en-US', 'en-US'], $identifiers);
        self::assertSame(
            [[$reportingMethod, self::NO_LOCALE_MESSAGE, E_USER_NOTICE]],
            $reports->calls,
        );
    }

    #[Test]
    public function readsTranslationsOfANameThatNamesNoLocaleAsEnUs(): void
    {
        $translations = \WP_Translation_Controller::get_instance();
        $name = $translations->get_locale();
        $reports = self::reportsOf('wp_trigger_error_run');
        $identifier = null;

        try {
            $translations->set_locale('de DE');
            self::triggeredErrors(static function () use (&$identifier): void {
                $identifier = self::coreTranslations()
                    ->translationLocale()
                    ->identifier();
            });
        } finally {
            $translations->set_locale($name);
        }

        self::assertSame('en-US', $identifier);
        self::assertSame(
            [[
                WordPressCoreTranslations::class . '::translationLocale',
                self::NO_LOCALE_MESSAGE,
                E_USER_NOTICE,
            ]],
            $reports->calls,
        );
    }

    private static function setLocaleOfTheNetwork(?string $name): void
    {
        if ($name === null) {
            delete_site_option('WPLANG');
        } else {
            update_site_option('WPLANG', $name);
        }
    }

    private static function setLocaleOfTheCurrentSite(?string $name): void
    {
        if ($name === null) {
            delete_option('WPLANG');
        } else {
            update_option('WPLANG', $name);
        }
    }

    /**
     * @return list<string>
     */
    private static function installedLocales(): array
    {
        return array_map(
            static fn(Locale $locale): string => $locale->identifier(),
            self::coreTranslations()->installedLocales(),
        );
    }
}
