<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Editor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\PageLocale;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\Locale;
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
     * @var list<array{Locale, array<string, scalar>}>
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
        $this->coreTranslations->determinedLocaleCode = 'en_US';
        $this->coreTranslations->configuredLocaleCode = 'en_US';
        $coreTranslations = $this->coreTranslations;
        $source = new SourceSpy(
            'acme/pets',
            static fn(): array => ['status'],
            function (Lookup $lookup) use ($coreTranslations): array {
                $this->contexts[] = [$lookup->locale(), $lookup->requestData()];

                $code = $coreTranslations->determinedLocaleCode;

                return array_map(
                    static fn(): Result
                        => Result::withValue("<b>pet</b> in {$code}"),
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
                new PageLocale(
                    $plugins,
                    $siteLocales,
                    $coreLocale,
                    $this->localeHooks,
                    $this->localeWrongUseReports,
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
     * @return iterable<string, array{SiteLocale|string}>
     */
    public static function waysToNameALocale(): iterable
    {
        yield 'its code' => ['uk'];
        yield 'its code in capitals' => ['UK'];
        yield 'a locale of that code' => [
            new SiteLocale('uk', isTranslatedByWordPress: false),
        ];
    }

    /**
     * the value is text that is not escaped,
     * and the locale of the request comes back after the read
     */
    #[Test]
    #[DataProvider('waysToNameALocale')]
    public function readsTheValueInTheLocaleWithTheRequestData(
        SiteLocale|string $locale,
    ): void {
        $result = $this->check(
            '((zminna source=acme/pets id=10 /))',
            $locale,
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in uk'), $result);
        self::assertEquals(
            [[
                new Locale('uk', isLoadedByWordPress: true),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
        self::assertSame('en_US', $this->coreTranslations->determinedLocaleCode);
        self::assertSame([], $this->coreTranslations->switchedFrom);
        self::assertSame([], $this->notification->wrongUses());
    }

    #[Test]
    public function readsInTheCurrentLocaleWithoutASwitch(): void
    {
        $this->coreTranslations->switchLocale(Code::from('uk'));

        $result = $this->check(
            '((zminna source=acme/pets id=10))',
            'uk',
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in uk'), $result);
        self::assertSame('uk', $this->coreTranslations->determinedLocaleCode);
        self::assertSame(['en_US'], $this->coreTranslations->switchedFrom);
    }

    #[Test]
    public function givesTheReasonOfATagWithoutAValue(): void
    {
        $result = $this->check('((zminna source=acme/pets id=10 /))', 'en_US');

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
        self::assertNull($this->check($text, 'en_US'));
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
            $this->check('((zminna source=acme/pets /))', 'en_US'),
        );
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * @return iterable<string, array{SiteLocale|string, string}>
     */
    public static function localesOutsideTheSite(): iterable
    {
        yield 'the code of another locale' => ['de_DE', 'de_DE'];
        yield 'another locale' => [
            new SiteLocale('de_DE', isTranslatedByWordPress: true),
            'de_DE',
        ];
        yield 'a text that is no locale code' => ['en US', 'en US'];
        yield 'an empty text' => ['', ''];
    }

    /**
     * no visitor sees the site in the locale
     */
    #[Test]
    #[DataProvider('localesOutsideTheSite')]
    public function refusesALocaleOutsideTheSite(
        SiteLocale|string $locale,
        string $reported,
    ): void {
        $result = $this->check(
            '((zminna source=acme/pets /))',
            $locale,
            ['status' => 'sold'],
        );

        self::assertNull($result);
        self::assertSame(
            [[WrongUse::UnknownLocale, [$reported, 'en_US, uk']]],
            $this->notification->wrongUses(),
        );
        self::assertSame([], $this->contexts);
        self::assertSame('en_US', $this->coreTranslations->determinedLocaleCode);
    }

    /**
     * a plugin translates the output of a page in such a locale,
     * which WordPress renders in its own locale
     */
    #[Test]
    public function readsALocaleThatWordPressDoesNotTranslateWithoutASwitch(
    ): void {
        $this->coreTranslations->installedLocaleCodes = ['en_US', 'de_DE'];
        $this->localeHooks->locales = static fn(array $locales)
            => [new SiteLocale('en_US', true), new SiteLocale('de_DE', false)];

        $result = $this->check(
            '((zminna source=acme/pets /))',
            'de_DE',
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in en_US'), $result);
        self::assertEquals(
            [[
                new Locale('de_DE', isLoadedByWordPress: false),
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
            => [...$locales, new SiteLocale('fr_FR', true)];

        $result = $this->check(
            '((zminna source=acme/pets /))',
            'fr_FR',
            ['status' => 'sold'],
        );

        self::assertEquals(Result::withValue('<b>pet</b> in en_US'), $result);
        self::assertEquals(
            [[
                new Locale('fr_FR', isLoadedByWordPress: false),
                ['status' => 'sold'],
            ]],
            $this->contexts,
        );
    }

    /**
     * @param array<mixed> $requestData
     */
    private function check(
        string $text,
        SiteLocale|string $locale,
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
