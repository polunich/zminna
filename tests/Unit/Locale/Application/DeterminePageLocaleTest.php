<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\HeaderTranslationPluginStub;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;

final class DeterminePageLocaleTest extends TestCase
{
    private CoreTranslationsSpy $coreTranslations;

    private HooksSpy $localeHooks;

    private WrongUseReportsSpy $localeWrongUseReports;

    private SitesStub $sites;

    protected function setUp(): void
    {
        $this->coreTranslations = new CoreTranslationsSpy();
        $this->localeHooks = new HooksSpy();
        $this->localeWrongUseReports = new WrongUseReportsSpy();
        $this->sites = new SitesStub();
    }

    #[Test]
    public function givesTheLocaleOfWordPressWithoutAPlugin(): void
    {
        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $this->determinePageLocale()(),
        );
    }

    /**
     * WordPress stays in its own locale,
     * so it does not load that of the plugin
     */
    #[Test]
    public function givesTheLocaleThatTheActivePluginGives(): void
    {
        $determinePageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'de-DE'),
        );

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('de-DE'),
                isLoadedByWordPress: false,
            ),
            $determinePageLocale(),
        );
    }

    #[Test]
    public function givesTheLocaleOfWordPressWhereThePluginNamesIt(): void
    {
        $determinePageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'uk'),
        );

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $determinePageLocale(),
        );
    }

    #[Test]
    public function givesTheLocaleOfAHeaderThatIsALocaleOfTheSite(): void
    {
        $this->localeHooks->locales = static fn(array $locales): array
            => [
                ...$locales,
                new SiteLocale(
                    Locale::fromIdentifier('de'),
                    isTranslatedByWordPress: false,
                ),
            ];
        $determinePageLocale = $this->determinePageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocale: 'de',
            ),
        );

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('de'),
                isLoadedByWordPress: false,
            ),
            $determinePageLocale(),
        );
    }

    #[Test]
    public function givesTheLocaleOfWordPressForAHeaderOfAnotherLocale(
    ): void {
        $determinePageLocale = $this->determinePageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocale: 'ja',
            ),
        );

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $determinePageLocale(),
        );
    }

    /**
     * the locale that the header names, and the locale of the page.
     * only the site that serves the request has `de`,
     * and only the other one has `ja`
     *
     * @return iterable<string, array{string, string}>
     */
    public static function headersInANetwork(): iterable
    {
        yield 'locale of the site that serves the request' => ['de', 'de'];
        yield 'locale of the other site' => ['ja', 'uk'];
    }

    /**
     * a page of one site may show a value of another one first
     */
    #[Test]
    #[DataProvider('headersInANetwork')]
    public function comparesAHeaderWithTheLocalesOfTheSiteThatServesTheRequest(
        string $header,
        string $pageLocale,
    ): void {
        $this->localeHooks->locales = fn(array $locales): array => [
            ...$locales,
            new SiteLocale(
                Locale::fromIdentifier(
                    $this->sites->currentId === 1 ? 'de' : 'ja',
                ),
                isTranslatedByWordPress: false,
            ),
        ];
        $determinePageLocale = $this->determinePageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocale: $header,
            ),
        );
        $identifiers = [];

        foreach ([2, 1] as $siteId) {
            $this->sites->currentId = $siteId;
            $identifiers[]
                = $determinePageLocale()->locale()->identifier();
        }

        self::assertSame([$pageLocale, $pageLocale], $identifiers);
    }

    /**
     * the locales of the site are read to check the header,
     * and a callback of their filter may show a value meanwhile
     */
    #[Test]
    public function givesACallbackOfTheLocalesTheLocaleOfWordPress(): void
    {
        $determinePageLocale = $this->determinePageLocale(
            new HeaderTranslationPluginStub(
                'X-Acme-Lang',
                pageLocale: 'en-US',
            ),
        );
        $meanwhile = [];
        $this->localeHooks->locales = static function (
            array $locales,
        ) use ($determinePageLocale, &$meanwhile): array {
            $meanwhile[] = $determinePageLocale();

            return $locales;
        };

        $locale = $determinePageLocale();

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('en-US'),
                isLoadedByWordPress: false,
            ),
            $locale,
        );
        self::assertEquals(
            [
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
            ],
            $meanwhile,
        );
    }

    #[Test]
    public function givesTheLocaleOfWordPressWhereThePluginLeavesIt(): void
    {
        $determinePageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(),
        );

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            $determinePageLocale(),
        );
    }

    #[Test]
    public function asksOnlyTheFirstActivePlugin(): void
    {
        $inactive = new TranslationPluginSpy(false, 'fr-FR');
        $first = new TranslationPluginSpy(pageLocale: 'de-DE');
        $second = new TranslationPluginSpy(pageLocale: 'pl-PL');

        $pageLocale
            = $this->determinePageLocale($inactive, $first, $second)();

        self::assertEquals(
            Locale::fromIdentifier('de-DE'),
            $pageLocale->locale(),
        );
        self::assertSame(0, $inactive->pageLocaleCallCount);
        self::assertSame(0, $second->pageLocaleCallCount);
    }

    /**
     * a callback of a filter of the plugin may show a value,
     * which asks for the locale while the plugin answers
     */
    #[Test]
    public function givesCodeOfThePluginTheLocaleOfWordPressMeanwhile(): void
    {
        $plugin = new TranslationPluginSpy(pageLocale: 'de-DE');
        $determinePageLocale = $this->determinePageLocale($plugin);
        $this->coreTranslations->translationLocale = 'fr-FR';
        $meanwhile = [];
        $plugin->pageLocaleListener = static function () use (
            $determinePageLocale,
            &$meanwhile,
        ): void {
            $meanwhile[] = $determinePageLocale()->locale()->identifier();
        };

        $identifiers = [
            $determinePageLocale()->locale()->identifier(),
            $determinePageLocale()->locale()->identifier(),
        ];

        self::assertSame(['de-DE', 'de-DE'], $identifiers);
        self::assertSame(['uk', 'uk'], $meanwhile);
        self::assertSame(2, $plugin->pageLocaleCallCount);
    }

    #[Test]
    public function givesACallbackOfTheFilterTheLocaleBeforeIt(): void
    {
        $determinePageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'de-DE'),
        );
        $wordPress = IdentifierStandard::WordPress;
        $this->localeHooks->pageLocale = static fn(): string
            => $determinePageLocale()->locale()->identifier($wordPress)
                . '_formal';

        $pageLocales = [$determinePageLocale(), $determinePageLocale()];

        self::assertEquals(
            [
                Locale::fromIdentifier('de-DE-formal'),
                Locale::fromIdentifier('de-DE-formal'),
            ],
            [$pageLocales[0]->locale(), $pageLocales[1]->locale()],
        );
    }

    #[Test]
    public function letsTheFilterDecideLastByAnIdentifier(): void
    {
        $this->localeHooks->pageLocale = static fn(): string => 'fr-fr';

        $pageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'de-DE'),
        )();

        self::assertEquals(
            new PageLocale(
                Locale::fromIdentifier('fr-FR'),
                isLoadedByWordPress: false,
            ),
            $pageLocale,
        );
        self::assertEquals(
            [Locale::fromIdentifier('de-DE')],
            $this->localeHooks->pageLocaleArguments,
        );
    }

    #[Test]
    public function readsATextOfTheFilterAsTheNameThatWordPressHas(): void
    {
        $this->localeHooks->pageLocale = static fn(): string => 'pt_PT_ao90';

        $pageLocale = $this->determinePageLocale()();

        self::assertEquals(
            Locale::fromIdentifier('pt-PT-ao1990'),
            $pageLocale->locale(),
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
        $this->coreTranslations->determinedLocaleListener
            = static function () use (&$askCount): void {
                $askCount++;
            };
        $this->localeHooks->pageLocale = static fn(): string => 'fr-FR';

        $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'de-DE'),
        )();

        self::assertSame(1, $askCount);
    }

    /**
     * @return iterable<string, array{Locale|SiteLocale, PageLocale}>
     */
    public static function localesOfTheFilter(): iterable
    {
        yield 'the locale of WordPress' => [
            Locale::fromIdentifier('uk'),
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
        ];
        yield 'another locale' => [
            Locale::fromIdentifier('fr-FR'),
            new PageLocale(
                Locale::fromIdentifier('fr-FR'),
                isLoadedByWordPress: false,
            ),
        ];
        yield 'a site locale that WordPress translates' => [
            new SiteLocale(
                Locale::fromIdentifier('fr-FR'),
                isTranslatedByWordPress: true,
            ),
            new PageLocale(
                Locale::fromIdentifier('fr-FR'),
                isLoadedByWordPress: false,
            ),
        ];
    }

    #[Test]
    #[DataProvider('localesOfTheFilter')]
    public function readsItselfWhetherWordPressLoadedTheLocaleOfTheFilter(
        Locale|SiteLocale $returned,
        PageLocale $expected,
    ): void {
        $this->localeHooks->pageLocale = static fn(): Locale|SiteLocale
            => $returned;

        $pageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'de-DE'),
        )();

        self::assertEquals($expected, $pageLocale);
    }

    #[Test]
    public function readsTheLocaleAnewAtEachCall(): void
    {
        $determinePageLocale = $this->determinePageLocale();
        $before = $determinePageLocale();
        $this->coreTranslations->determinedLocale = 'de-DE';

        self::assertEquals(
            [
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
            ],
            [$before, $determinePageLocale()],
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function noLocales(): iterable
    {
        yield 'empty text' => ['', '""'];
        yield 'text that names no locale' => ['de DE', '"de DE"'];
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
        $determinePageLocale = $this->determinePageLocale(
            new TranslationPluginSpy(pageLocale: 'de-DE'),
        );

        $pageLocales = [$determinePageLocale(), $determinePageLocale()];

        self::assertEquals(
            [
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
            ],
            $pageLocales,
        );
        self::assertSame(
            [[
                DeterminePageLocale::class . '::__invoke',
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
        $plugin = new TranslationPluginSpy(pageLocale: 'de-DE');
        $plugin->pageLocaleListener = static function (): void {
            if (\Fiber::getCurrent() !== null) {
                \Fiber::suspend();
            }
        };
        $determinePageLocale = $this->determinePageLocale($plugin);
        $waiting = new \Fiber(
            static fn(): string
                => $determinePageLocale()->locale()->identifier(),
        );
        $waiting->start();

        $beside = $determinePageLocale()->locale()->identifier();
        $waiting->resume();

        self::assertSame('de-DE', $beside);
        self::assertSame('de-DE', $waiting->getReturn());
    }

    private function determinePageLocale(
        TranslationPlugin ...$translationPlugins,
    ): DeterminePageLocale {
        $plugins = new Plugins(
            array_values($translationPlugins),
            Extensions::calls(),
        );

        return new DeterminePageLocale(
            $plugins,
            new SiteLocales(
                $plugins,
                $this->coreTranslations,
                $this->localeHooks,
                $this->localeWrongUseReports,
                $this->sites,
            ),
            new CoreLocale($this->coreTranslations),
            $this->localeHooks,
            $this->localeWrongUseReports,
            $this->sites,
        );
    }
}
