<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Editor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Source\Application\Editor\PreviewTag;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\CoreTranslationsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\HooksSpy as LocaleHooksSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy as LocaleWrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Reading\PlaceholderReplacerFake;
use Polunich\Zminna\Tests\Unit\Source\Application\Reading\ServedRequestStub;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SourceSpy;

final class PreviewTagTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private ServedRequestStub $servedRequest;

    private CoreTranslationsSpy $coreTranslations;

    private LocaleHooksSpy $localeHooks;

    private LocaleWrongUseReportsSpy $localeWrongUseReports;

    /**
     * the locale and the request data of each lookup of the source
     *
     * @var list<array{PageLocale, array<string, scalar>}>
     */
    private array $contexts = [];

    private PreviewTag $previewTag;

    private Notification $notification;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->failureReports = new FailureReportsSpy();
        $this->servedRequest = new ServedRequestStub();
        $this->coreTranslations = new CoreTranslationsSpy();
        $this->localeHooks = new LocaleHooksSpy();
        $this->localeWrongUseReports = new LocaleWrongUseReportsSpy();
        $this->coreTranslations->determinedLocale = 'en-US';
        $this->coreTranslations->configuredLocale = 'en-US';
        $coreTranslations = $this->coreTranslations;
        $source = new SourceSpy(
            'acme/pets',
            static fn(): array => ['status'],
            function (Lookup $lookup) use ($coreTranslations): array {
                $this->contexts[] = [
                    $lookup->pageLocale(),
                    $lookup->requestData(),
                ];

                $identifier = $coreTranslations->determinedLocale;

                return array_map(
                    static fn(): Result
                        => Result::withValue("<b>pet</b> in {$identifier}"),
                    $lookup->argumentSets(),
                );
            },
        );
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($source): void {
            $registry->registerSource($source);
        };
        $registeredEntries = new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            [],
        );
        $plugins = new Plugins([], Extensions::calls());
        $siteLocales = new SiteLocales(
            $plugins,
            $this->coreTranslations,
            $this->localeHooks,
            $this->localeWrongUseReports,
            new SitesStub(),
        );
        $coreLocale = new CoreLocale(
            $this->coreTranslations,
        );
        $this->previewTag = new PreviewTag(
            new Reader(
                $registeredEntries,
                new RequestData(
                    $this->servedRequest,
                    $this->hooks,
                    $this->wrongUseReports,
                ),
                new FormatResult(
                    $registeredEntries,
                    new FormatterDeclarations($this->failureReports),
                    $this->hooks,
                    $this->wrongUseReports,
                    $this->failureReports,
                    new PlaceholderReplacerFake(),
                ),
                new DeterminePageLocale(
                    $plugins,
                    $siteLocales,
                    $coreLocale,
                    $this->localeHooks,
                    $this->localeWrongUseReports,
                    new SitesStub(),
                ),
                $plugins,
                new SitesStub(),
                $this->failureReports,
                new PlaceholderReplacerFake(),
                new RuntimeCacheStub(),
            ),
            $siteLocales,
            $coreLocale,
            $this->lifecycle,
        );
        $this->notification = new Notification();
    }

    /**
     * @return iterable<string, array{SiteLocale|Locale|string}>
     */
    public static function waysToNameALocale(): iterable
    {
        yield 'its identifier' => ['uk'];
        yield 'its identifier in capitals' => ['UK'];
        yield 'the locale' => [Locale::fromIdentifier('uk')];
        yield 'a site locale that holds the locale' => [
            new SiteLocale(
                Locale::fromIdentifier('uk'),
                isTranslatedByWordPress: false,
            ),
        ];
    }

    /**
     * the value is text that is not escaped,
     * and the locale of the request comes back after the read
     */
    #[Test]
    #[DataProvider('waysToNameALocale')]
    public function readsTheValueInTheLocaleWithTheRequestData(
        SiteLocale|Locale|string $locale,
    ): void {
        $result = $this->check(
            '((zminna source=acme/pets id=10 /))',
            $locale,
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in uk'), $result);
        self::assertEquals(
            [[
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
        self::assertSame('en-US', $this->coreTranslations->determinedLocale);
        self::assertSame([], $this->coreTranslations->switchedFrom);
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * WordPress is switched to the language pack `uk`,
     * which knows no extension,
     * so the locale of the read is not one that WordPress loaded
     */
    #[Test]
    public function readsInALocaleWithAnExtensionInsideASwitchToItsWords(): void
    {
        $locale = Locale::fromIdentifier('uk-u-nu-latn');
        $this->localeHooks->locales = static fn(array $locales): array => [
            ...$locales,
            new SiteLocale($locale, isTranslatedByWordPress: true),
        ];

        $result = $this->check(
            '((zminna source=acme/pets id=10 /))',
            $locale,
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in uk'), $result);
        self::assertEquals(
            [[
                new PageLocale($locale, isLoadedByWordPress: false),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
        self::assertSame('en-US', $this->coreTranslations->determinedLocale);
    }

    #[Test]
    public function readsInTheCurrentLocaleWithoutASwitch(): void
    {
        $this->coreTranslations->switchLocale(Locale::fromIdentifier('uk'));

        $result = $this->check(
            '((zminna source=acme/pets id=10))',
            'uk',
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in uk'), $result);
        self::assertSame('uk', $this->coreTranslations->determinedLocale);
        self::assertSame(['en-US'], $this->coreTranslations->switchedFrom);
    }

    #[Test]
    public function givesTheReasonOfATagWithoutAValue(): void
    {
        $result = $this->check('((zminna source=acme/pets id=10 /))', 'en-US');

        self::assertEquals(
            Result::withoutValue(Reason::RequestDataMissing),
            $result,
        );
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function otherTexts(): iterable
    {
        yield 'no tag' => ['pets', []];
        yield 'a closing tag' => ['((/zminna))', []];
        yield 'two tags' => [
            '((zminna source=a /))((zminna source=b /))',
            [],
        ];
        yield 'text before the tag' => [' ((zminna source=a /))', []];
        yield 'text after the tag' => ['((zminna source=a /)) ', []];
        yield 'a text that starts as a tag' => [
            '((zminna source=a',
            ['missing_end'],
        ];
    }

    /**
     * @param list<string> $defect the defect that the report names, if any
     */
    #[Test]
    #[DataProvider('otherTexts')]
    public function refusesATextThatIsNotExactlyOneTag(
        string $text,
        array $defect,
    ): void {
        self::assertNull($this->check($text, 'en-US'));
        self::assertSame(
            [[
                $defect === [] ? WrongUse::NoTag : WrongUse::DefectiveTag,
                [$text, ...$defect],
            ]],
            $this->notification->wrongUses(),
        );
        self::assertSame([], $this->contexts);
    }

    /**
     * @return iterable<string, array{array<mixed>, WrongUse, list<string>}>
     */
    public static function wrongRequestData(): iterable
    {
        yield 'a key that is no string' => [
            [5 => 'sold'],
            WrongUse::NonStringRequestDataKey,
            ['5'],
        ];
        yield 'a value that is no scalar' => [
            ['status' => ['sold']],
            WrongUse::NonScalarRequestDataValue,
            ['"status"', 'array'],
        ];
        yield 'null' => [
            ['status' => null],
            WrongUse::NonScalarRequestDataValue,
            ['"status"', 'null'],
        ];
    }

    /**
     * @param array<mixed> $requestData
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongRequestData')]
    public function refusesRequestDataThatAreNoScalarsUnderStringKeys(
        array $requestData,
        WrongUse $wrongUse,
        array $arguments,
    ): void {
        $result = $this->check(
            '((zminna source=acme/pets id=10 /))',
            'uk',
            $requestData,
        );

        self::assertNull($result);
        self::assertSame(
            [[$wrongUse, $arguments]],
            $this->notification->wrongUses(),
        );
        self::assertSame([], $this->contexts);
    }

    #[Test]
    public function reportsAWrongTextAndWrongRequestDataTogether(): void
    {
        self::assertNull($this->check('pets', 'uk', [5 => 'sold']));
        self::assertSame(
            [
                [WrongUse::NoTag, ['pets']],
                [WrongUse::NonStringRequestDataKey, ['5']],
            ],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function refusesACheckBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        self::assertNull(
            $this->check('((zminna source=acme/pets /))', 'ja'),
        );
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * @return iterable<string, array{SiteLocale|Locale|string, string}>
     */
    public static function localesOutsideTheSite(): iterable
    {
        yield 'the identifier of another locale' => ['de-DE', 'de-DE'];
        yield 'the name that WordPress has for another locale' => [
            'de_DE',
            'de_DE',
        ];
        yield 'another locale' => [Locale::fromIdentifier('de-DE'), 'de-DE'];
        yield 'a site locale that holds another locale' => [
            new SiteLocale(
                Locale::fromIdentifier('de-DE'),
                isTranslatedByWordPress: true,
            ),
            'de-DE',
        ];
        yield 'a text that names no locale' => ['en US', 'en US'];
        yield 'an empty text' => ['', ''];
    }

    /**
     * no visitor sees the site in the locale
     */
    #[Test]
    #[DataProvider('localesOutsideTheSite')]
    public function refusesALocaleOutsideTheSite(
        SiteLocale|Locale|string $locale,
        string $reported,
    ): void {
        $result = $this->check(
            '((zminna source=acme/pets /))',
            $locale,
            ['status' => 'sold'],
        );

        self::assertNull($result);
        self::assertSame(
            [[WrongUse::UnknownLocale, [$reported, 'en-US, uk']]],
            $this->notification->wrongUses(),
        );
        self::assertSame([], $this->contexts);
        self::assertSame('en-US', $this->coreTranslations->determinedLocale);
    }

    /**
     * a plugin translates the output of a page in such a locale,
     * which WordPress renders in its own locale
     */
    #[Test]
    public function readsALocaleThatWordPressDoesNotTranslateWithoutASwitch(
    ): void {
        $this->coreTranslations->installedLocales = ['en-US', 'de-DE'];
        $this->localeHooks->locales = static fn(array $locales)
            => [
                new SiteLocale(Locale::fromIdentifier('en-US'), true),
                new SiteLocale(Locale::fromIdentifier('de-DE'), false),
            ];

        $result = $this->check(
            '((zminna source=acme/pets /))',
            'de-DE',
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in en-US'), $result);
        self::assertEquals(
            [[
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
        self::assertSame([], $this->coreTranslations->switchedFrom);
    }

    /**
     * a site may name a locale as one that WordPress translates
     * while WordPress holds no core translation of it
     */
    #[Test]
    public function readsALocaleWhoseTranslationWordPressLacksAsNotLoaded(
    ): void {
        $this->localeHooks->locales = static fn(array $locales)
            => [
                ...$locales,
                new SiteLocale(Locale::fromIdentifier('fr-FR'), true),
            ];

        $result = $this->check(
            '((zminna source=acme/pets /))',
            'fr-FR',
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in en-US'), $result);
        self::assertEquals(
            [[
                new PageLocale(
                    Locale::fromIdentifier('fr-FR'),
                    isLoadedByWordPress: false,
                ),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textsOfALocaleThatWordPressNamesOtherwise(): iterable
    {
        yield 'the name that WordPress has for it' => [
            'pt_PT_ao90',
            'pt-PT-ao1990',
        ];
        yield 'its identifier' => ['pt-PT-ao1990', 'pt-PT-ao1990'];
        yield 'the name that WordPress has for a locale with an extension' => [
            'de_DE',
            'de-DE-u-nu-latn',
        ];
    }

    #[Test]
    #[DataProvider('textsOfALocaleThatWordPressNamesOtherwise')]
    public function readsATextAsTheNameOfWordPressOrAsAnIdentifier(
        string $text,
        string $identifier,
    ): void {
        $this->localeHooks->locales = static fn(array $locales)
            => [
                ...$locales,
                new SiteLocale(Locale::fromIdentifier($identifier), false),
            ];

        $this->check(
            '((zminna source=acme/pets /))',
            $text,
            ['status' => 'sold'],
        );

        self::assertEquals(
            [[
                new PageLocale(
                    Locale::fromIdentifier($identifier),
                    isLoadedByWordPress: false,
                ),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * @param array<mixed> $requestData
     */
    private function check(
        string $text,
        SiteLocale|Locale|string $locale,
        array $requestData = [],
    ): ?Result {
        return ($this->previewTag)(
            $text,
            $locale,
            $requestData,
            $this->notification,
        );
    }
}
