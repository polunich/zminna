<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\Report\WrongUse;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\TranslationPluginSpy;

final class SiteLocalesTest extends TestCase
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
    public function givesTheLocaleOfTheSiteAndTheInstalledOnesOfWordPress(
    ): void {
        $this->coreTranslations->configuredLocaleCode = 'de_DE';
        $this->coreTranslations->installedLocaleCodes = [
            'en_US',
            'uk',
            'de_DE',
        ];

        self::assertEquals(
            [
                new SiteLocale('de_DE', true),
                new SiteLocale('en_US', true),
                new SiteLocale('uk', true),
            ],
            $this->siteLocales()->all(),
        );
    }

    #[Test]
    public function givesTheLocalesOfTheActivePlugin(): void
    {
        $locales = [new SiteLocale('en_US', true), new SiteLocale('fr', false)];

        $given = $this->siteLocales(
            new TranslationPluginSpy(
                false,
                null,
                [new SiteLocale('pl_PL', true)],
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
    public function keepsTheFirstLocaleOfACodeThatThePluginRepeats(): void
    {
        $first = new SiteLocale('de', true);
        $other = new SiteLocale('fr', false);

        $given = $this->siteLocales(new TranslationPluginSpy(locales: [
            $first,
            $other,
            new SiteLocale('de', false),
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
            [new SiteLocale('uk', true), new SiteLocale('en_US', true)],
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
            [new SiteLocale('uk', true), new SiteLocale('en_US', true)],
            $inside,
        );
        self::assertEquals([new SiteLocale('uk', true)], $given);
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

        self::assertEquals([new SiteLocale('uk', true)], $siteLocales->all());
    }

    #[Test]
    public function readsTheLocalesOnceInARequest(): void
    {
        $plugin = new TranslationPluginSpy();
        $siteLocales = $this->siteLocales($plugin);

        $siteLocales->all();
        $siteLocales->find(Code::from('uk'));

        self::assertSame(1, $plugin->localesCallCount);
        self::assertSame(
            1,
            $this->coreTranslations->installedLocaleCodesCallCount,
        );
        self::assertCount(1, $this->localeHooks->localesArguments);
    }

    #[Test]
    public function letsTheFilterChangeTheLocalesFound(): void
    {
        $added = new SiteLocale('fr', false);
        $this->localeHooks->locales = static fn(array $locales): array
            => [...$locales, $added];

        $given = $this->siteLocales()->all();

        self::assertEquals(
            [
                new SiteLocale('uk', true),
                new SiteLocale('en_US', true),
                $added,
            ],
            $given,
        );
        self::assertEquals(
            [[new SiteLocale('uk', true), new SiteLocale('en_US', true)]],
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
            1 => new SiteLocale('en_US', true),
            'fr' => new SiteLocale('fr', false),
        ];

        $locales = $this->siteLocales()->all();

        self::assertEquals(
            [new SiteLocale('en_US', true), new SiteLocale('fr', false)],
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
            [new SiteLocale('uk', true), new SiteLocale('en_US', true)],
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
    public function leavesOutAnEntryThatIsNoLocaleOrRepeatsACode(): void
    {
        $this->localeHooks->locales = static fn(): array => [
            new SiteLocale('uk', true),
            'en_US',
            new SiteLocale('uk', false),
            new SiteLocale('fr', false),
        ];

        $locales = $this->siteLocales()->all();

        self::assertEquals(
            [new SiteLocale('uk', true), new SiteLocale('fr', false)],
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

    #[Test]
    public function findsTheLocaleOfACode(): void
    {
        $siteLocales = $this->siteLocales();

        self::assertEquals(
            new SiteLocale('en_US', true),
            $siteLocales->find(Code::from('en_US')),
        );
        self::assertNull($siteLocales->find(Code::from('de_DE')));
    }

    private function siteLocales(
        TranslationPluginSpy ...$plugins,
    ): SiteLocales {
        return new SiteLocales(
            new Plugins(array_values($plugins), Extensions::calls()),
            $this->coreTranslations,
            $this->localeHooks,
            $this->localeWrongUseReports,
        );
    }
}
