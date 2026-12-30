<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\IdentifierStandard;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;

final class SiteLocalesTest extends TestCase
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
    public function givesTheLocaleOfTheSiteAndTheInstalledOnesOfWordPress(
    ): void {
        $this->coreTranslations->configuredLocale = 'de-DE';
        $this->coreTranslations->installedLocales = [
            'en-US',
            'uk',
            'de-DE',
        ];

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('de-DE'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
                new SiteLocale(Locale::fromIdentifier('uk'), true),
            ],
            $this->siteLocales()->all(),
        );
    }

    #[Test]
    public function givesTheLocalesOfTheActivePlugin(): void
    {
        $locales = [
            new SiteLocale(Locale::fromIdentifier('en-US'), true),
            new SiteLocale(Locale::fromIdentifier('fr'), false),
        ];

        $given = $this->siteLocales(
            new TranslationPluginSpy(
                false,
                null,
                [new SiteLocale(Locale::fromIdentifier('pl-PL'), true)],
            ),
            new TranslationPluginSpy(locales: $locales),
        )->all();

        self::assertSame($locales, $given);
    }

    /**
     * the repetition is removed before the filter runs:
     * otherwise it would be reported as a wrong use of the filter
     */
    #[Test]
    public function keepsTheFirstOfALocaleThatThePluginRepeats(): void
    {
        $first = new SiteLocale(Locale::fromIdentifier('de'), true);
        $other = new SiteLocale(Locale::fromIdentifier('fr'), false);

        $given = $this->siteLocales(new TranslationPluginSpy(locales: [
            $first,
            $other,
            new SiteLocale(Locale::fromIdentifier('de'), false),
        ]))->all();

        self::assertSame([$first, $other], $given);
        self::assertSame(
            [[$first, $other]],
            $this->localeHooks->localesArguments,
        );
        self::assertSame([], $this->localeWrongUseReports->wrongUses);
    }

    #[Test]
    public function givesThoseOfWordPressWhereThePluginOffersNoList(): void
    {
        $given = $this->siteLocales(new TranslationPluginSpy())->all();

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
            ],
            $given,
        );
    }

    /**
     * a callback of the filter may preview a tag in one of the locales
     */
    #[Test]
    public function givesTheLocalesFoundToACallbackOfTheFilter(): void
    {
        $siteLocales = $this->siteLocales();
        $inside = null;
        $this->localeHooks->locales = static function (
            array $locales,
        ) use ($siteLocales, &$inside): array {
            $inside = $siteLocales->all();

            return array_slice($locales, 0, 1);
        };

        $given = $siteLocales->all();

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
            ],
            $inside,
        );
        self::assertEquals(
            [new SiteLocale(Locale::fromIdentifier('uk'), true)],
            $given,
        );
        self::assertSame($given, $siteLocales->all());
        self::assertCount(1, $this->localeHooks->localesArguments);
    }

    /**
     * the filter that threw has given no locales,
     * so the next read asks it again
     */
    #[Test]
    public function appliesTheFilterAgainAfterItThrew(): void
    {
        $siteLocales = $this->siteLocales();
        $this->localeHooks->locales = static function (): never {
            throw new \RuntimeException('no database.');
        };

        try {
            $siteLocales->all();
            self::fail('the filter did not throw.');
        } catch (\RuntimeException) {
        }

        $this->localeHooks->locales = static fn(array $locales): array
            => array_slice($locales, 0, 1);

        self::assertEquals(
            [new SiteLocale(Locale::fromIdentifier('uk'), true)],
            $siteLocales->all(),
        );
    }

    #[Test]
    public function readsTheLocalesOnceInARequest(): void
    {
        $plugin = new TranslationPluginSpy();
        $siteLocales = $this->siteLocales($plugin);

        $siteLocales->all();
        $siteLocales->find(Locale::fromIdentifier('uk'));

        self::assertSame(1, $plugin->localesCallCount);
        self::assertSame(
            1,
            $this->coreTranslations->installedLocalesCallCount,
        );
        self::assertCount(1, $this->localeHooks->localesArguments);
    }

    /**
     * a page may show values of several sites in turn
     */
    #[Test]
    public function readsTheLocalesOfEachSiteOfANetworkOnce(): void
    {
        $this->coreTranslations->installedLocales = ['en-US'];
        $siteLocales = $this->siteLocales();
        $identifiers = [];

        foreach ([1 => 'uk', 2 => 'de-DE'] as $siteId => $configuredLocale) {
            $this->sites->currentId = $siteId;
            $this->coreTranslations->configuredLocale = $configuredLocale;
            $identifiers[] = self::identifiers($siteLocales->all());
        }

        $this->sites->currentId = 1;
        $identifiers[] = self::identifiers($siteLocales->all());

        self::assertSame(
            [['uk', 'en-US'], ['de-DE', 'en-US'], ['uk', 'en-US']],
            $identifiers,
        );
        self::assertCount(2, $this->localeHooks->localesArguments);
    }

    /**
     * a callback of the filter may look at another site,
     * whose locales pass through the filter as those of the first one do
     */
    #[Test]
    public function givesACallbackOfTheFilterTheLocalesOfAnotherSite(): void
    {
        $this->coreTranslations->configuredLocale = 'uk';
        $this->coreTranslations->installedLocales = [];
        $siteLocales = $this->siteLocales();
        $ofTheOtherSite = [];
        $this->localeHooks->locales = function (
            array $locales,
        ) use ($siteLocales, &$ofTheOtherSite): array {
            if ($this->sites->currentId === 1) {
                $this->coreTranslations->configuredLocale = 'de-DE';
                $ofTheOtherSite = $this->sites
                    ->within(2, static fn(): array => $siteLocales->all());
            }

            return [
                ...$locales,
                new SiteLocale(Locale::fromIdentifier('fr'), false),
            ];
        };

        $ofTheFirstSite = $siteLocales->all();

        self::assertSame(
            [['uk', 'fr'], ['de-DE', 'fr']],
            [
                self::identifiers($ofTheFirstSite),
                self::identifiers($ofTheOtherSite),
            ],
        );
    }

    #[Test]
    public function letsTheFilterChangeTheLocalesFound(): void
    {
        $added = new SiteLocale(Locale::fromIdentifier('fr'), false);
        $this->localeHooks->locales = static fn(array $locales): array
            => [...$locales, $added];

        $given = $this->siteLocales()->all();

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
                $added,
            ],
            $given,
        );
        self::assertEquals(
            [[
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
            ]],
            $this->localeHooks->localesArguments,
        );
    }

    /**
     * a site leaves a locale out with `array_filter()`,
     * which leaves a gap in the keys
     */
    #[Test]
    public function takesTheLocalesOfTheFilterUnderAnyKeys(): void
    {
        $this->localeHooks->locales = static fn(): array => [
            1 => new SiteLocale(Locale::fromIdentifier('en-US'), true),
            'fr' => new SiteLocale(Locale::fromIdentifier('fr'), false),
        ];

        $locales = $this->siteLocales()->all();

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
                new SiteLocale(Locale::fromIdentifier('fr'), false),
            ],
            $locales,
        );
        self::assertSame([], $this->localeWrongUseReports->wrongUses);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function nonArrays(): iterable
    {
        yield 'text' => ['fr', 'string'];
        yield 'null' => [null, 'null'];
    }

    #[Test]
    #[DataProvider('nonArrays')]
    public function keepsTheLocalesFoundWhereTheFilterGivesNoArray(
        mixed $given,
        string $type,
    ): void {
        $this->localeHooks->locales = static fn(): mixed => $given;

        $locales = $this->siteLocales()->all();

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
            ],
            $locales,
        );
        self::assertSame(
            [[
                SiteLocales::class . '::all',
                WrongUse::NonArrayLocales,
                [$type],
            ]],
            $this->localeWrongUseReports->wrongUses,
        );
    }

    #[Test]
    public function leavesOutAnEntryThatIsNoLocaleOrRepeatsOne(): void
    {
        $this->localeHooks->locales = static fn(): array => [
            new SiteLocale(Locale::fromIdentifier('uk'), true),
            'en_US',
            new SiteLocale(Locale::fromIdentifier('uk'), false),
            new SiteLocale(Locale::fromIdentifier('fr'), false),
        ];

        $locales = $this->siteLocales()->all();

        self::assertEquals(
            [
                new SiteLocale(Locale::fromIdentifier('uk'), true),
                new SiteLocale(Locale::fromIdentifier('fr'), false),
            ],
            $locales,
        );
        self::assertSame(
            [
                [
                    SiteLocales::class . '::all',
                    WrongUse::InvalidLocalesEntry,
                    ['string'],
                ],
                [
                    SiteLocales::class . '::all',
                    WrongUse::RepeatedLocalesEntry,
                    ['uk'],
                ],
            ],
            $this->localeWrongUseReports->wrongUses,
        );
    }

    /**
     * @return iterable<string, array{SiteLocale|Locale|string, string}>
     */
    public static function namesOfALocaleOfTheSite(): iterable
    {
        yield 'the locale' => [
            Locale::fromIdentifier('pt-PT-ao1990'),
            'pt-PT-ao1990',
        ];
        yield 'a site locale that holds the locale' => [
            new SiteLocale(Locale::fromIdentifier('pt-PT-ao1990'), true),
            'pt-PT-ao1990',
        ];
        yield 'its BCP 47 identifier' => ['pt-PT-ao1990', 'pt-PT-ao1990'];
        yield 'its CLDR identifier' => ['pt_PT_ao1990', 'pt-PT-ao1990'];
        yield 'its identifier in another case' => [
            'PT-pt-AO1990',
            'pt-PT-ao1990',
        ];
        yield 'its name in WordPress, which is no Unicode identifier' => [
            'pt_PT_ao90',
            'pt-PT-ao1990',
        ];
        yield 'the identifier of a locale with an extension' => [
            'de-DE-u-nu-latn',
            'de-DE-u-nu-latn',
        ];
        yield 'the name in WordPress of a locale with an extension' => [
            'de_DE',
            'de-DE-u-nu-latn',
        ];
        yield 'the name in WordPress of a locale with a private use' => [
            'de_AT_sie',
            'de-AT-x-sie',
        ];
    }

    #[Test]
    #[DataProvider('namesOfALocaleOfTheSite')]
    public function findsTheLocaleThatAValueNames(
        SiteLocale|Locale|string $named,
        string $identifier,
    ): void {
        $this->addLocales('pt-PT-ao1990', 'de-DE-u-nu-latn', 'de-AT-x-sie');

        self::assertEquals(
            new SiteLocale(Locale::fromIdentifier($identifier), false),
            $this->siteLocales()->find($named),
        );
    }

    /**
     * @return iterable<string, array{SiteLocale|Locale|string}>
     */
    public static function namesOfNoLocaleOfTheSite(): iterable
    {
        yield 'another locale' => [Locale::fromIdentifier('fr')];
        yield 'the locale without its extension' => [
            Locale::fromIdentifier('de-DE'),
        ];
        yield 'a site locale that holds another locale' => [
            new SiteLocale(Locale::fromIdentifier('fr'), true),
        ];
        yield 'the identifier of another locale' => ['fr'];
        yield 'the identifier of the locale without its extension' => [
            'de-DE',
        ];
        yield 'the name in WordPress in another case' => ['PT_pt_AO90'];
        yield 'the name in WordPress with another separator' => [
            'pt-PT-ao90',
        ];
        yield 'a text that names no locale' => ['pt PT'];
        yield 'an empty text' => [''];
    }

    #[Test]
    #[DataProvider('namesOfNoLocaleOfTheSite')]
    public function findsNoLocaleThatTheSiteDoesNotHave(
        SiteLocale|Locale|string $named,
    ): void {
        $this->addLocales('pt-PT-ao1990', 'de-DE-u-nu-latn');

        self::assertNull($this->siteLocales()->find($named));
    }

    /**
     * WordPress has one name for both locales, `de_DE`
     */
    #[Test]
    public function findsTheLocaleOfAnIdentifierBeforeOneOfTheSameName(
    ): void {
        $this->addLocales('de-DE-u-nu-latn', 'de-DE');

        self::assertEquals(
            new SiteLocale(Locale::fromIdentifier('de-DE'), false),
            $this->siteLocales()->find('de_DE'),
        );
    }

    #[Test]
    public function findsTheFirstOfTheLocalesOfOneNameInWordPress(): void
    {
        $this->addLocales('de-DE-u-nu-latn', 'de-DE-u-ca-gregory');

        self::assertEquals(
            new SiteLocale(Locale::fromIdentifier('de-DE-u-nu-latn'), false),
            $this->siteLocales()->find('de_DE'),
        );
    }

    /**
     * @return iterable<string, array{IdentifierStandard}>
     */
    public static function standards(): iterable
    {
        foreach (IdentifierStandard::cases() as $standard) {
            yield $standard->value => [$standard];
        }
    }

    /**
     * the locale has a variant that WordPress spells in its own way,
     * an extension and a private use
     */
    #[Test]
    #[DataProvider('standards')]
    public function findsALocaleByItsIdentifierInEveryStandard(
        IdentifierStandard $standard,
    ): void {
        $locale = Locale::fromIdentifier('pt-PT-ao1990-u-nu-latn-x-sie');
        $this->addLocales($locale->identifier());

        self::assertEquals(
            new SiteLocale($locale, false),
            $this->siteLocales()->find($locale->identifier($standard)),
        );
    }

    private function addLocales(string ...$identifiers): void
    {
        $this->localeHooks->locales = static fn(array $locales): array => [
            ...$locales,
            ...array_map(
                static fn(string $identifier): SiteLocale => new SiteLocale(
                    Locale::fromIdentifier($identifier),
                    isTranslatedByWordPress: false,
                ),
                array_values($identifiers),
            ),
        ];
    }

    private function siteLocales(
        TranslationPluginSpy ...$plugins,
    ): SiteLocales {
        return new SiteLocales(
            new Plugins(array_values($plugins), Extensions::calls()),
            $this->coreTranslations,
            $this->localeHooks,
            $this->localeWrongUseReports,
            $this->sites,
        );
    }

    /**
     * @param list<SiteLocale> $siteLocales
     *
     * @return list<string>
     */
    private static function identifiers(array $siteLocales): array
    {
        return array_map(
            static fn(SiteLocale $siteLocale): string
                => $siteLocale->locale()->identifier(),
            $siteLocales,
        );
    }
}
