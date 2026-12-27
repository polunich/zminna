<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\PageLocale;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\HeaderTranslationPluginStub;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;

final class PageLocaleTest extends TestCase
{
    private CoreTranslationsSpy $coreTranslations;

    private HooksSpy $localeHooks;

    private WrongUseReportsSpy $localeWrongUseReports;

    protected function setUp(): void
    {
        $this->coreTranslations = new CoreTranslationsSpy();
        $this->localeHooks = new HooksSpy();
        $this->localeWrongUseReports = new WrongUseReportsSpy();
    }

    #[Test]
    public function givesTheLocaleOfWordPressWithoutAPlugin(): void
    {
        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $this->pageLocale()(),
        );
    }

    /**
     * WordPress stays in its own locale,
     * so it does not load that of the plugin
     */
    #[Test]
    public function givesTheLocaleThatTheActivePluginGives(): void
    {
        $pageLocale = $this->pageLocale(
            new TranslationPluginSpy(pageLocaleCode: 'de_DE'),
        );

        self::assertEquals(
            new Locale('de_DE', isLoadedByWordPress: false),
            $pageLocale(),
        );
    }

    #[Test]
    public function givesTheLocaleOfWordPressWhereThePluginNamesIt(): void
    {
        $pageLocale = $this->pageLocale(
            new TranslationPluginSpy(pageLocaleCode: 'uk'),
        );

        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $pageLocale(),
        );
    }

    #[Test]
    public function givesTheLocaleOfAHeaderThatIsALocaleOfTheSite(): void
    {
        $this->localeHooks->locales = static fn(array $locales): array
            => [
                ...$locales,
                new SiteLocale('de', isTranslatedByWordPress: false),
            ];
        $pageLocale = $this->pageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocaleCode: 'de',
            ),
        );

        self::assertEquals(
            new Locale('de', isLoadedByWordPress: false),
            $pageLocale(),
        );
    }

    #[Test]
    public function givesTheLocaleOfWordPressForAHeaderOfAnotherLocale(
    ): void {
        $pageLocale = $this->pageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocaleCode: 'ja',
            ),
        );

        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $pageLocale(),
        );
    }

    /**
     * a callback of the filter of the locales may show a value,
     * which asks for the locale while the locales are read for the header,
     * here one of a locale that the site has before the filter
     */
    #[Test]
    public function givesACallbackOfTheLocalesTheLocaleOfWordPress(): void
    {
        $pageLocale = $this->pageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocaleCode: 'en_US',
            ),
        );
        $meanwhile = [];
        $this->localeHooks->locales = static function (
            array $locales,
        ) use ($pageLocale, &$meanwhile): array {
            $meanwhile[] = $pageLocale();

            return $locales;
        };

        $locale = $pageLocale();

        self::assertEquals(
            new Locale('en_US', isLoadedByWordPress: false),
            $locale,
        );
        self::assertEquals(
            [new Locale('uk', isLoadedByWordPress: true)],
            $meanwhile,
        );
    }

    #[Test]
    public function givesTheLocaleOfWordPressWhereThePluginLeavesIt(): void
    {
        $pageLocale = $this->pageLocale(new TranslationPluginSpy());

        self::assertEquals(
            new Locale('uk', isLoadedByWordPress: true),
            $pageLocale(),
        );
    }

    #[Test]
    public function asksOnlyTheFirstActivePlugin(): void
    {
        $inactive = new TranslationPluginSpy(false, 'fr_FR');
        $first = new TranslationPluginSpy(pageLocaleCode: 'de_DE');
        $second = new TranslationPluginSpy(pageLocaleCode: 'pl_PL');

        $locale = $this->pageLocale($inactive, $first, $second)();

        self::assertSame('de_DE', $locale->code());
        self::assertSame(0, $inactive->pageLocaleCodeCallCount);
        self::assertSame(0, $second->pageLocaleCodeCallCount);
    }

    /**
     * a callback of a filter of the plugin may show a value,
     * which asks for the locale while the plugin answers
     */
    #[Test]
    public function givesCodeOfThePluginTheLocaleOfWordPressMeanwhile(): void
    {
        $plugin = new TranslationPluginSpy(pageLocaleCode: 'de_DE');
        $pageLocale = $this->pageLocale($plugin);
        $this->coreTranslations->translationLocaleCode = 'fr_FR';
        $meanwhile = [];
        $plugin->pageLocaleCodeListener = static function () use (
            $pageLocale,
            &$meanwhile,
        ): void {
            $meanwhile[] = $pageLocale()->code();
        };

        $codes = [$pageLocale()->code(), $pageLocale()->code()];

        self::assertSame(['de_DE', 'de_DE'], $codes);
        self::assertSame(['uk', 'uk'], $meanwhile);
        self::assertSame(2, $plugin->pageLocaleCodeCallCount);
    }

    #[Test]
    public function givesACallbackOfTheFilterTheLocaleBeforeIt(): void
    {
        $pageLocale = $this->pageLocale(
            new TranslationPluginSpy(pageLocaleCode: 'de_DE'),
        );
        $this->localeHooks->pageLocale = static fn(): string
            => $pageLocale()->code() . '_formal';

        self::assertSame('de_DE_formal', $pageLocale()->code());
        self::assertSame('de_DE_formal', $pageLocale()->code());
    }

    #[Test]
    public function letsTheFilterDecideLastByALocaleCode(): void
    {
        $this->localeHooks->pageLocale = static fn(): string => 'fr-fr';

        $locale = $this->pageLocale(
            new TranslationPluginSpy(pageLocaleCode: 'de_DE'),
        )();

        self::assertEquals(
            new Locale('fr_FR', isLoadedByWordPress: false),
            $locale,
        );
        self::assertEquals(
            [new Locale('de_DE', isLoadedByWordPress: false)],
            $this->localeHooks->pageLocaleArguments,
        );
    }

    /**
     * each time WordPress determines its locale,
     * the callbacks of its filters run
     */
    #[Test]
    public function asksWordPressForItsLocaleOnceAtACall(): void
    {
        $askCount = 0;
        $this->coreTranslations->determinedLocaleCodeListener
            = static function () use (&$askCount): void {
                $askCount++;
            };
        $this->localeHooks->pageLocale = static fn(): string => 'fr_FR';

        $this->pageLocale(new TranslationPluginSpy(pageLocaleCode: 'de_DE'))();

        self::assertSame(1, $askCount);
    }

    /**
     * @return iterable<string, array{Locale|SiteLocale, Locale}>
     */
    public static function localesOfTheFilter(): iterable
    {
        yield 'the locale of WordPress as one that it did not load' => [
            new Locale('uk', isLoadedByWordPress: false),
            new Locale('uk', isLoadedByWordPress: true),
        ];
        yield 'another locale as one that WordPress loaded' => [
            new Locale('fr_FR', isLoadedByWordPress: true),
            new Locale('fr_FR', isLoadedByWordPress: false),
        ];
        yield 'a locale of the site' => [
            new SiteLocale('fr_FR', isTranslatedByWordPress: true),
            new Locale('fr_FR', isLoadedByWordPress: false),
        ];
    }

    #[Test]
    #[DataProvider('localesOfTheFilter')]
    public function readsItselfWhetherWordPressLoadedTheLocaleOfTheFilter(
        Locale|SiteLocale $returned,
        Locale $expected,
    ): void {
        $this->localeHooks->pageLocale = static fn(): Locale|SiteLocale
            => $returned;

        $locale = $this->pageLocale(
            new TranslationPluginSpy(pageLocaleCode: 'de_DE'),
        )();

        self::assertEquals($expected, $locale);
    }

    #[Test]
    public function readsTheLocaleAnewAtEachCall(): void
    {
        $pageLocale = $this->pageLocale();
        $before = $pageLocale();
        $this->coreTranslations->determinedLocaleCode = 'de_DE';

        self::assertEquals(
            [
                new Locale('uk', isLoadedByWordPress: true),
                new Locale('de_DE', isLoadedByWordPress: false),
            ],
            [$before, $pageLocale()],
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function noLocales(): iterable
    {
        yield 'empty text' => ['', '""'];
        yield 'text that is no locale code' => ['de DE', '"de DE"'];
        yield 'null' => [null, 'null'];
        yield 'number' => [5, 'int'];
    }

    #[Test]
    #[DataProvider('noLocales')]
    public function keepsTheLocaleFoundWhereTheFilterGivesNone(
        mixed $given,
        string $reported,
    ): void {
        $this->localeHooks->pageLocale = static fn(): mixed => $given;
        $pageLocale = $this->pageLocale();

        $locales = [$pageLocale(), $pageLocale()];

        self::assertEquals(
            [
                new Locale('uk', isLoadedByWordPress: true),
                new Locale('uk', isLoadedByWordPress: true),
            ],
            $locales,
        );
        self::assertSame(
            [[
                PageLocale::class . '::__invoke',
                WrongUse::InvalidPageLocale,
                [$reported],
            ]],
            $this->localeWrongUseReports->wrongUses,
        );
    }

    /**
     * a part of a page may wait in a fiber while the plugin answers:
     * the code that goes on meanwhile is no code of the plugin
     */
    #[Test]
    public function asksThePluginBesideACallThatWaitsInAnotherFiber(): void
    {
        $plugin = new TranslationPluginSpy(pageLocaleCode: 'de_DE');
        $plugin->pageLocaleCodeListener = static function (): void {
            if (\Fiber::getCurrent() !== null) {
                \Fiber::suspend();
            }
        };
        $pageLocale = $this->pageLocale($plugin);
        $waiting = new \Fiber(
            static fn(): string => $pageLocale()->code(),
        );
        $waiting->start();

        $beside = $pageLocale()->code();
        $waiting->resume();

        self::assertSame('de_DE', $beside);
        self::assertSame('de_DE', $waiting->getReturn());
    }

    private function pageLocale(
        TranslationPlugin ...$translationPlugins,
    ): PageLocale {
        $plugins = new Plugins(
            array_values($translationPlugins),
            Extensions::calls(),
        );

        return new PageLocale(
            $plugins,
            new SiteLocales(
                $plugins,
                $this->coreTranslations,
                $this->localeHooks,
                $this->localeWrongUseReports,
            ),
            new CoreLocale($this->coreTranslations),
            $this->localeHooks,
            $this->localeWrongUseReports,
        );
    }
}
