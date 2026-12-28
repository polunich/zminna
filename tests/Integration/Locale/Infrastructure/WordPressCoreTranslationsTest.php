<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\WordPressCoreTranslations;
use Polunich\Zminna\Tests\Integration\Harness\WordPressTestCase;

final class WordPressCoreTranslationsTest extends WordPressTestCase
{
    private const NO_CODE_MESSAGE = 'WordPress names its locale "de DE", which'
        . ' is no locale code, so values show as in en_US. a locale'
        . ' code is letters, then parts of letters and digits after "_" or'
        . ' "-", such as "de_DE". check the language of the site and the'
        . ' plugins that filter the locale.';

    #[Test]
    public function givesTheLocaleThatWordPressDeterminesAtTheMoment(): void
    {
        $coreTranslations = self::coreTranslations();
        $before = $coreTranslations->determinedLocaleCode()->text();
        add_filter('determine_locale', static fn(): string => 'de_DE');

        self::assertSame('en_US', $before);
        self::assertSame(
            'de_DE',
            $coreTranslations->determinedLocaleCode()->text(),
        );
    }

    /**
     * a callback of a filter of the locale may show a value,
     * whose read takes this locale, so reading it applies no such filter
     */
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

        $code = self::coreTranslations()->translationLocaleCode()->text();

        self::assertSame(['en_US', []], [$code, $applied]);
    }

    #[Test]
    public function givesTheLocaleOfTheTranslationsOfASwitch(): void
    {
        $coreTranslations = self::coreTranslations();
        $codes = [];

        try {
            $coreTranslations->switchLocale(Code::from('de_DE'));
            $codes[] = $coreTranslations->translationLocaleCode()->text();
            $coreTranslations->restoreLocale();
            $codes[] = $coreTranslations->translationLocaleCode()->text();
        } finally {
            restore_current_locale();
        }

        self::assertSame(['de_DE', 'en_US'], $codes);
    }

    #[Test]
    public function givesTheLocaleOfTheSite(): void
    {
        add_filter('locale', static fn(): string => 'de_DE');

        self::assertSame(
            'de_DE',
            self::coreTranslations()->configuredLocaleCode()->text(),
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
            'en_US',
            self::coreTranslations()->configuredLocaleCode()->text(),
        );
    }

    /**
     * `en_US` comes first and once, as WordPress offers it with no file
     */
    #[Test]
    public function givesTheInstalledLocales(): void
    {
        add_filter(
            'get_available_languages',
            static fn(): array => ['uk', 'en_US', 'uk'],
        );

        self::assertSame(['en_US', 'uk'], self::installedLocaleCodes());
    }

    #[Test]
    public function leavesOutALanguagePackWhoseNameIsNoLocaleCode(): void
    {
        add_filter(
            'get_available_languages',
            static fn(): array => ['uk', 'not a code', 'de_DE'],
        );

        self::assertSame(
            ['en_US', 'uk', 'de_DE'],
            self::installedLocaleCodes(),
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
        $german = Code::from('de_DE');
        $steps = [];

        try {
            $steps[] = $coreTranslations->switchLocale($german);
            $steps[] = $coreTranslations->determinedLocaleCode()->text();
            $steps[] = $coreTranslations->switchLocale($german);
            $steps[] = $coreTranslations->switchLocale(Code::from('uk'));
            $coreTranslations->restoreLocale();
            $steps[] = $coreTranslations->determinedLocaleCode()->text();
        } finally {
            restore_current_locale();
        }

        self::assertSame([true, 'de_DE', false, false, 'en_US'], $steps);
    }

    /**
     * WordPress switches to a locale by the name of its language pack,
     * which may write the code in another form.
     * the locale switcher lists the language packs when it is made
     */
    #[Test]
    public function switchesToTheLanguagePackThatTheCodeStandsFor(): void
    {
        $switcher = $GLOBALS['wp_locale_switcher'];
        add_filter(
            'get_available_languages',
            static fn(): array => ['DE_de'],
        );
        $switcherOfThePack = new \WP_Locale_Switcher();
        $switcherOfThePack->init();
        $GLOBALS['wp_locale_switcher'] = $switcherOfThePack;
        $coreTranslations = self::coreTranslations();
        $steps = [];

        try {
            $steps[] = $coreTranslations->switchLocale(
                Code::from('de_DE'),
            );
            $steps[] = determine_locale();
        } finally {
            restore_current_locale();
            $GLOBALS['wp_locale_switcher'] = $switcher;
        }

        self::assertSame([true, 'DE_de'], $steps);
    }

    /**
     * WordPress builds a mail in the locale of its reader,
     * and a preview of a tag inside it leaves that locale in place
     */
    #[Test]
    public function restoresTheLocaleOfTheSwitchAroundItsOwn(): void
    {
        $coreTranslations = self::coreTranslations();
        $codes = [];

        try {
            switch_to_locale('de_DE');
            $coreTranslations->switchLocale(Code::from('en_US'));
            $codes[] = $coreTranslations->determinedLocaleCode()->text();
            $coreTranslations->restoreLocale();
            $codes[] = $coreTranslations->determinedLocaleCode()->text();
        } finally {
            restore_current_locale();
        }

        self::assertSame(['en_US', 'de_DE'], $codes);
    }

    /**
     * the filter through which a site may name its locale by any text,
     * with the read of the locale and the method that reports it
     *
     * @return iterable<string, array{
     *     string,
     *     \Closure(WordPressCoreTranslations): Code,
     *     string,
     * }>
     */
    public static function filtersOfALocale(): iterable
    {
        yield 'the locale that WordPress determines' => [
            'determine_locale',
            static fn(WordPressCoreTranslations $coreTranslations): Code
                => $coreTranslations->determinedLocaleCode(),
            WordPressCoreTranslations::class . '::determinedLocaleCode',
        ];
        yield 'the locale of the site' => [
            'locale',
            static fn(WordPressCoreTranslations $coreTranslations): Code
                => $coreTranslations->configuredLocaleCode(),
            WordPressCoreTranslations::class . '::configuredLocaleCode',
        ];
    }

    /**
     * @param \Closure(WordPressCoreTranslations): Code $read
     */
    #[Test]
    #[DataProvider('filtersOfALocale')]
    public function readsANameThatIsNoLocaleCodeAsEnUsAndReportsItOnce(
        string $filter,
        \Closure $read,
        string $reportingMethod,
    ): void {
        add_filter($filter, static fn(): string => 'de DE');
        $coreTranslations = self::coreTranslations();
        $reports = self::reportsOf('wp_trigger_error_run');
        $codes = [];

        self::triggeredErrors(
            static function () use ($coreTranslations, $read, &$codes): void {
                $codes[] = $read($coreTranslations)->text();
                $codes[] = $read($coreTranslations)->text();
            },
        );

        self::assertSame(['en_US', 'en_US'], $codes);
        self::assertSame(
            [[$reportingMethod, self::NO_CODE_MESSAGE, E_USER_NOTICE]],
            $reports->calls,
        );
    }

    #[Test]
    public function readsTranslationsOfANameThatIsNoLocaleCodeAsEnUs(): void
    {
        $translations = \WP_Translation_Controller::get_instance();
        $name = $translations->get_locale();
        $reports = self::reportsOf('wp_trigger_error_run');
        $code = null;

        try {
            $translations->set_locale('de DE');
            self::triggeredErrors(static function () use (&$code): void {
                $code = self::coreTranslations()
                    ->translationLocaleCode()
                    ->text();
            });
        } finally {
            $translations->set_locale($name);
        }

        self::assertSame('en_US', $code);
        self::assertSame(
            [[
                WordPressCoreTranslations::class . '::translationLocaleCode',
                self::NO_CODE_MESSAGE,
                E_USER_NOTICE,
            ]],
            $reports->calls,
        );
    }

    /**
     * @return list<string>
     */
    private static function installedLocaleCodes(): array
    {
        return array_map(
            static fn(Code $code): string => $code->text(),
            self::coreTranslations()->installedLocaleCodes(),
        );
    }
}
