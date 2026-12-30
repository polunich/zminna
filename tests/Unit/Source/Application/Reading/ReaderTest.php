<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Reading;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Formatting\Formatting;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Context;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Reason;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Locale\Application\CoreTranslationsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\HooksSpy as LocaleHooksSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\Report\WrongUseReportsSpy as LocaleWrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin\MultilingualTextTranslationPluginFake;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\RuntimeCacheStub;
use Polunich\Zminna\Tests\Unit\Shared\Application\SitesStub;
use Polunich\Zminna\Tests\Unit\Source\Application\FormatterSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SourceSpy;

final class ReaderTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private ServedRequestStub $servedRequest;

    private SitesStub $sites;

    private RuntimeCacheStub $runtimeCache;

    private PlaceholderReplacerFake $placeholderReplacer;

    private CoreTranslationsSpy $coreTranslations;

    private LocaleHooksSpy $localeHooks;

    private LocaleWrongUseReportsSpy $localeWrongUseReports;

    /**
     * @var list<TranslationPlugin>
     */
    private array $translationPlugins = [];

    protected function setUp(): void
    {
        $this->placeholderReplacer = new PlaceholderReplacerFake();
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->failureReports = new FailureReportsSpy();
        $this->servedRequest = new ServedRequestStub();
        $this->sites = new SitesStub();
        $this->runtimeCache = new RuntimeCacheStub();
        $this->coreTranslations = new CoreTranslationsSpy();
        $this->localeHooks = new LocaleHooksSpy();
        $this->localeWrongUseReports = new LocaleWrongUseReportsSpy();
    }

    #[Test]
    public function readsNoSourceForNoTag(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        $results = $this->reader()->results([]);

        self::assertSame([], $results);
        self::assertSame(0, $this->hooks->fireRegisterCount);
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function givesNoResultBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        self::assertNull($this->reader()->results([self::tag('acme/a', 'p')]));
    }

    #[Test]
    public function readsEachSourceOnceForEachOfItsArgumentSetsInOrder(): void
    {
        $a = SourceSpy::echoing('acme/a');
        $b = SourceSpy::echoing('acme/b');

        $results = $this->reader($a, $b)->results([
            self::tag('acme/a', '2.x'),
            self::tag('acme/b', 'y'),
            self::tag('acme/a', '1.x'),
            self::tag('acme/a', '2.x'),
        ]);

        self::assertSame(
            ['key=2.x', 'key=y', 'key=1.x', 'key=2.x'],
            self::values($results),
        );
        self::assertSame([['2.x', '1.x']], self::askedKeys($a));
        self::assertSame([['y']], self::askedKeys($b));
    }

    #[Test]
    public function readsAValueThatLooksLikeANumber(): void
    {
        $source = SourceSpy::echoing('acme/a');

        $results = $this->reader($source)->results([
            self::tag('acme/a', '616'),
            self::tag('acme/a', '0616'),
        ]);

        self::assertSame(['key=616', 'key=0616'], self::values($results));
        self::assertSame([['616', '0616']], self::askedKeys($source));
    }

    #[Test]
    public function readsTheSameArgumentsOnceWhateverTheirOrderInTheTag(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $first = new Tag(
            '((zminna source=acme/a id=1 meta=x /))',
            'acme/a',
            ['id' => '1', 'meta' => 'x'],
            false,
        );
        $second = new Tag(
            '((zminna meta=x source=acme/a id=1))',
            'acme/a',
            ['id' => '1', 'meta' => 'x'],
            true,
        );

        $results = $this->reader($source)->results([$first, $second]);

        self::assertSame(
            ['id=1 meta=x', 'id=1 meta=x'],
            self::values($results),
        );
        self::assertSame(
            [[['id' => '1', 'meta' => 'x']]],
            $source->askedArguments(),
        );
    }

    #[Test]
    public function readsArgumentsThatOnlyOneTagGivesApart(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $tags = [
            new Tag('((zminna source=acme/a /))', 'acme/a', [], false),
            new Tag(
                '((zminna source=acme/a id=1 /))',
                'acme/a',
                ['id' => '1'],
                false,
            ),
        ];

        $results = $this->reader($source)->results($tags);

        self::assertSame(['', 'id=1'], self::values($results));
        self::assertSame([[[], ['id' => '1']]], $source->askedArguments());
    }

    #[Test]
    public function givesSourceNotRegisteredForAnUnknownSource(): void
    {
        $results = $this->reader()->results([self::tag('acme/a', 'p')]);

        self::assertSame(
            [Reason::SourceNotRegistered],
            self::reasons($results),
        );
    }

    /**
     * PHP turns a key of an array that is a decimal integer into an integer,
     * and the grammar of a tag accepts such a name
     *
     * @return iterable<string, array{string}>
     */
    public static function namesThatLookLikeNumbers(): iterable
    {
        yield 'digits' => ['2026'];
        yield 'a negative number' => ['-5'];
    }

    #[Test]
    #[DataProvider('namesThatLookLikeNumbers')]
    public function givesSourceNotRegisteredForANameThatLooksLikeANumber(
        string $name,
    ): void {
        $results = $this->reader()->results([self::tag($name, 'p')]);

        self::assertSame(
            [Reason::SourceNotRegistered],
            self::reasons($results),
        );
    }

    #[Test]
    public function givesASourceTheRequestDataUnderItsKeys(): void
    {
        $this->hooks->requestData = [
            'status' => 'available',
            'quantity' => 2,
        ];
        $source = SourceSpy::echoing('acme/a', ['quantity']);

        $this->reader($source)->results([self::tag('acme/a', 'p')]);

        self::assertSame(['quantity' => 2], $source->lookups[0]->requestData());
    }

    #[Test]
    public function readsNoRequestDataForASourceWithoutKeys(): void
    {
        $source = SourceSpy::echoing('acme/a');

        $this->reader($source)->results([self::tag('acme/a', 'p')]);

        self::assertSame(0, $this->hooks->requestDataCallCount);
        self::assertSame([], $source->lookups[0]->requestData());
    }

    #[Test]
    public function givesRequestDataMissingWithoutCallingTheSource(): void
    {
        $this->hooks->requestData = ['status' => 'available'];
        $source = SourceSpy::echoing('acme/a', ['status', 'quantity']);

        $results = $this->reader($source)->results([self::tag('acme/a', 'p')]);

        self::assertSame([Reason::RequestDataMissing], self::reasons($results));
        self::assertSame([], $source->lookups);
    }

    #[Test]
    public function givesASourceTheLocaleOfEachRead(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $reader->results([self::tag('acme/a', 'p')]);
        $this->coreTranslations->determinedLocale = 'de-DE';

        $reader->results([self::tag('acme/a', 'p')]);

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
            array_map(
                static fn(Lookup $lookup): PageLocale => $lookup->pageLocale(),
                $source->lookups,
            ),
        );
    }

    #[Test]
    public function readsForTheContextItIsGivenAlone(): void
    {
        $this->hooks->requestData = ['status' => 'available'];
        $source = SourceSpy::echoing('acme/a', ['status']);
        $reader = $this->reader($source);
        $pageLocale = new PageLocale(
            Locale::fromIdentifier('de-DE'),
            isLoadedByWordPress: false,
        );

        $results = $reader->results(
            [self::tag('acme/a', 'p')],
            new Context($pageLocale, ['status' => 'sold', 'page' => '2']),
        );

        self::assertSame(['key=p'], self::values($results));
        self::assertSame($pageLocale, $source->lookups[0]->pageLocale());
        self::assertSame(['status' => 'sold'], $source->lookups[0]->requestData());
        self::assertSame(0, $this->hooks->requestDataCallCount);
        self::assertSame([], $this->localeHooks->pageLocaleArguments);
    }

    #[Test]
    public function givesAFormatterTheLocaleOfEachRead(): void
    {
        $formatter = FormatterSpy::bracketing('acme/price');
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($formatter): void {
            $registry->registerFormatter($formatter);
        };
        $reader = $this->reader(SourceSpy::echoing('acme/a'));
        $tag = new Tag(
            '((zminna source=acme/a key=p format=acme/price /))',
            'acme/a',
            ['key' => 'p'],
            false,
            'acme/price',
            [],
        );

        $german = new PageLocale(
            Locale::fromIdentifier('de-DE'),
            isLoadedByWordPress: false,
        );

        $reader->results([$tag]);
        $reader->results([$tag], new Context($german));

        self::assertEquals(
            [
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: true,
                ),
                $german,
            ],
            array_map(
                static fn(Formatting $formatting): PageLocale
                    => $formatting->pageLocale(),
                $formatter->formattings,
            ),
        );
    }

    #[Test]
    public function asksASourceForItsKeysOncePerRequest(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);

        $reader->results([self::tag('acme/a', 'p')]);
        $reader->results([self::tag('acme/a', 'q')]);

        self::assertSame(1, $source->requestDataKeysCallCount);
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, Failure, list<string>}>
     */
    public static function wrongKeys(): iterable
    {
        yield 'throws' => [
            static fn(): never => throw new \RuntimeException('no keys.'),
            Failure::SourceThrew,
            ['RuntimeException', 'no keys.'],
        ];
        yield 'not strings' => [
            static fn(): array => ['status', 5],
            Failure::SourceGaveWrongKeys,
            [],
        ];
    }

    /**
     * @param \Closure(): mixed $keys
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongKeys')]
    public function givesSourceFailedForKeysOutsideTheContract(
        \Closure $keys,
        Failure $failure,
        array $arguments,
    ): void {
        $source = new SourceSpy('acme/a', $keys, static fn(): array => []);
        $reader = $this->reader($source);

        $firstResults = $reader->results([self::tag('acme/a', 'p')]);
        $secondResults = $reader->results([self::tag('acme/a', 'p')]);

        self::assertSame([Reason::SourceFailed], self::reasons($firstResults));
        self::assertSame([Reason::SourceFailed], self::reasons($secondResults));
        self::assertSame([], $source->lookups);
        self::assertSame(
            [[SourceSpy::class . '::requestDataKeys', $failure, $arguments]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<
     *     string,
     *     array{\Closure(Lookup): mixed, Failure, list<string>}
     * >
     */
    public static function wrongResults(): iterable
    {
        yield 'throws' => [
            static fn(): never => throw new \RuntimeException('timeout.'),
            Failure::SourceThrew,
            ['RuntimeException', 'timeout.'],
        ];
        yield 'one result too few' => [
            static fn(): array => [Result::withValue('1')],
            Failure::SourceGaveWrongResults,
            ['2'],
        ];
        yield 'one result too many' => [
            static fn(): array => array_fill(0, 3, Result::withValue('1')),
            Failure::SourceGaveWrongResults,
            ['2'],
        ];
        yield 'not a list' => [
            static fn(): array => [
                'p' => Result::withValue('1'),
                'q' => Result::withValue('2'),
            ],
            Failure::SourceGaveWrongResults,
            ['2'],
        ];
        yield 'a value that is no result' => [
            static fn(): array => [Result::withValue('1'), '2'],
            Failure::SourceGaveWrongResults,
            ['2'],
        ];
    }

    /**
     * @param \Closure(Lookup): mixed $results
     * @param list<string> $arguments
     */
    #[Test]
    #[DataProvider('wrongResults')]
    public function givesSourceFailedForResultsOutsideTheContract(
        \Closure $results,
        Failure $failure,
        array $arguments,
    ): void {
        $source = new SourceSpy('acme/a', static fn(): array => [], $results);

        $givenResults = $this->reader($source)->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/a', 'q'),
        ]);

        self::assertSame(
            [Reason::SourceFailed, Reason::SourceFailed],
            self::reasons($givenResults),
        );
        self::assertSame(
            [[SourceSpy::class . '::results', $failure, $arguments]],
            $this->failureReports->failures,
        );
    }

    #[Test]
    public function readsTheOtherSourcesWhenOneFails(): void
    {
        $failing = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): never => throw new \RuntimeException('down.'),
        );
        $working = SourceSpy::echoing('acme/b');

        $results = $this->reader($failing, $working)->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/b', 'q'),
        ]);

        self::assertSame([null, 'key=q'], self::values($results));
        self::assertSame([Reason::SourceFailed, null], self::reasons($results));
    }

    /**
     * @return iterable<string, array{Reason}>
     */
    public static function reservedReasons(): iterable
    {
        yield 'source not registered' => [Reason::SourceNotRegistered];
        yield 'formatter not registered' => [Reason::FormatterNotRegistered];
        yield 'value not formatted' => [Reason::ValueNotFormatted];
        yield 'formatter failed' => [Reason::FormatterFailed];
    }

    #[Test]
    #[DataProvider('reservedReasons')]
    public function givesSourceFailedForAReasonThatNoSourceMayGive(
        Reason $reason,
    ): void {
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [
                Result::withoutValue($reason),
                Result::withoutValue(Reason::ValueNotFound),
            ],
        );

        $results = $this->reader($source)->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/a', 'q'),
        ]);

        self::assertSame(
            [Reason::SourceFailed, Reason::ValueNotFound],
            self::reasons($results),
        );
        self::assertSame(
            [[
                SourceSpy::class . '::results',
                Failure::SourceGaveReservedReason,
                [$reason->value],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * HTML and JSON cannot show the value,
     * so the tag has none and shows its fallback
     */
    #[Test]
    public function givesSourceFailedForAValueThatIsNoUtf8(): void
    {
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [
                Result::withValue("caf\xE9"),
                Result::withValue("caf\u{E9}"),
            ],
        );

        $results = $this->reader($source)->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/a', 'q'),
        ]);

        self::assertSame(
            [Reason::SourceFailed, null],
            self::reasons($results),
        );
        self::assertSame(
            [[
                SourceSpy::class . '::results',
                Failure::SourceGaveNonUtf8Value,
                [],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<string, array{Reason}>
     */
    public static function sourceReasons(): iterable
    {
        $reservedReasons = array_column(
            iterator_to_array(self::reservedReasons(), false),
            0,
        );

        foreach (Reason::cases() as $reason) {
            if (!in_array($reason, $reservedReasons, true)) {
                yield $reason->value => [$reason];
            }
        }
    }

    #[Test]
    #[DataProvider('sourceReasons')]
    public function keepsAReasonThatASourceGives(Reason $reason): void
    {
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [Result::withoutValue($reason)],
        );

        $results = $this->reader($source)->results([self::tag('acme/a', 'p')]);

        self::assertSame([$reason], self::reasons($results));
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function remembersEveryResultForTheRestOfTheRequest(): void
    {
        $failing = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): never => throw new \RuntimeException('down.'),
        );
        $source = SourceSpy::echoing('acme/b');
        $reader = $this->reader($failing, $source);
        $reader->results([self::tag('acme/a', 'p'), self::tag('acme/b', 'p')]);

        $results = $reader->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/b', 'q'),
            self::tag('acme/b', 'p'),
        ]);

        self::assertSame([null, 'key=q', 'key=p'], self::values($results));
        self::assertSame(Reason::SourceFailed, self::reasons($results)[0]);
        self::assertSame([['p']], self::askedKeys($failing));
        self::assertSame([['p'], ['q']], self::askedKeys($source));
        self::assertCount(1, $this->failureReports->failures);
    }

    #[Test]
    public function readsAgainOnAnotherSite(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $reader->results([self::tag('acme/a', 'p')]);
        $this->sites->currentId = 2;

        $reader->results([self::tag('acme/a', 'p')]);

        self::assertSame([['p'], ['p']], self::askedKeys($source));
    }

    #[Test]
    public function readsAgainInAnotherLocale(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $reader->results([self::tag('acme/a', 'p')]);
        $this->coreTranslations->determinedLocale = 'de-DE';

        $reader->results([self::tag('acme/a', 'p')]);
        $this->coreTranslations->determinedLocale = 'uk';
        $reader->results([self::tag('acme/a', 'p')]);

        self::assertSame([['p'], ['p']], self::askedKeys($source));
    }

    #[Test]
    public function readsAgainWhatItInvalidates(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $tags = [self::tag('acme/a', 'p'), self::tag('acme/a', 'q')];
        $reader->results($tags);

        $reader->invalidate('acme/a', [new ArgumentSet(['key' => 'q'])]);
        $reader->results($tags);
        $reader->invalidate('acme/a', null);
        $reader->results($tags);
        $reader->invalidate('acme/a', [new ArgumentSet([])]);
        $reader->results($tags);

        self::assertSame(
            [['p', 'q'], ['q'], ['p', 'q'], ['p', 'q']],
            self::askedKeys($source),
        );
    }

    /**
     * a source may show a text with the tag whose value it gives,
     * as the title of a post may hold the tag of that title
     */
    #[Test]
    public function givesNoValueToATagWhoseReadLeadsToItself(): void
    {
        $tag = self::tag('acme/a', 'p');
        $reader = $this->reader();
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [Result::withValue(
                'a, ' . self::reasons($reader->results([$tag]))[0]?->value,
            )],
        );
        $this->register($source);

        $results = $reader->results([$tag]);

        self::assertSame(['a, source_failed'], self::values($results));
        self::assertSame([['p']], self::askedKeys($source));
        self::assertSame(
            [[
                Reader::class . '::results',
                Failure::ReadLedToItself,
                [$tag->text()],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * the source reads the second tag for the value of the first,
     * which is no read of the same tags inside itself
     */
    #[Test]
    public function readsATagInsideAReadOfMoreTags(): void
    {
        $reader = $this->reader();
        $this->register(new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(Lookup $lookup): array => array_map(
                static fn(ArgumentSet $argumentSet): Result
                    => Result::withValue(match ($argumentSet->toArray()) {
                        ['key' => 'p'] => 'first and ' . implode(self::values(
                            $reader->results([self::tag('acme/a', 'q')]),
                        )),
                        default => 'second',
                    }),
                $lookup->argumentSets(),
            ),
        ));

        $results = $reader->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/a', 'q'),
        ]);

        self::assertSame(['first and second', 'second'], self::values($results));
        self::assertSame([], $this->failureReports->failures);
    }

    /**
     * the context and the site of an inner read,
     * which differ in one thing from those of the read around it
     *
     * @return iterable<string, array{Context, int}>
     */
    public static function contextsOfAnInnerRead(): iterable
    {
        $ukrainian = new PageLocale(
            Locale::fromIdentifier('uk'),
            isLoadedByWordPress: true,
        );

        yield 'another locale' => [
            new Context(
                new PageLocale(
                    Locale::fromIdentifier('de'),
                    isLoadedByWordPress: true,
                ),
                ['status' => 'sold'],
            ),
            1,
        ];
        yield 'the same locale as one that WordPress did not load' => [
            new Context(
                new PageLocale(
                    Locale::fromIdentifier('uk'),
                    isLoadedByWordPress: false,
                ),
                ['status' => 'sold'],
            ),
            1,
        ];
        yield 'other request data' => [
            new Context($ukrainian, ['status' => 'available']),
            1,
        ];
        yield 'another site' => [
            new Context($ukrainian, ['status' => 'sold']),
            2,
        ];
    }

    /**
     * a source may show the value of the same tag in another locale,
     * for other request data or on another site of the network
     */
    #[Test]
    #[DataProvider('contextsOfAnInnerRead')]
    public function readsATagInsideItsReadInAnotherContext(
        Context $context,
        int $siteId,
    ): void {
        $tag = self::tag('acme/a', 'p');
        $reader = $this->reader();
        $depth = 0;
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => ['status'],
            function () use ($reader, $tag, $context, $siteId, &$depth): array {
                if (++$depth > 1) {
                    return [Result::withValue('inner')];
                }

                $this->sites->currentId = $siteId;
                $inner = self::values($reader->results([$tag], $context));
                $this->sites->currentId = 1;

                return [Result::withValue('outer, ' . $inner[0])];
            },
        );
        $this->register($source);

        $results = $reader->results([$tag], new Context(
            new PageLocale(
                Locale::fromIdentifier('uk'),
                isLoadedByWordPress: true,
            ),
            ['status' => 'sold'],
        ));

        self::assertSame(['outer, inner'], self::values($results));
        self::assertSame([], $this->failureReports->failures);
    }

    /**
     * each read runs the filter, whether the source is read or not
     */
    #[Test]
    public function givesNoValueToATagThatTheFilterOfItsTextShows(): void
    {
        $tag = self::tag('acme/a', 'p');
        $reader = $this->reader(SourceSpy::echoing('acme/a'));
        $this->hooks->valueText = static fn(string $valueText): string
            => $valueText . ', '
                . self::reasons($reader->results([$tag]))[0]?->value;

        self::assertSame(
            ['key=p, source_failed'],
            self::values($reader->results([$tag])),
        );
        self::assertSame(
            ['key=p, source_failed'],
            self::values($reader->results([$tag])),
        );
    }

    /**
     * a source may give a text that it kept with its placeholders,
     * such as the rendered title of a post
     */
    #[Test]
    public function putsTheValuesIntoATextThatASourceGives(): void
    {
        $this->placeholderReplacer->values = ['placeholder' => '12'];
        $reader = $this->reader(new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [
                Result::withValue('title placeholder'),
                Result::withoutValue(Reason::ValueNotFound),
            ],
        ));

        $results = $reader->results([
            self::tag('acme/a', 'p'),
            self::tag('acme/a', 'q'),
        ]);

        self::assertSame(['title 12', null], self::values($results));
        self::assertSame(
            ['title placeholder'],
            $this->placeholderReplacer->texts,
        );
    }

    /**
     * any source may give a text of WordPress,
     * in which the plugin keeps every translation;
     * a localized text is in the locale already
     */
    #[Test]
    public function takesTheTextOfTheLocaleOutOfAMultilingualText(): void
    {
        $this->translationPlugins = [
            new MultilingualTextTranslationPluginFake(),
        ];
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [
                Result::withValue('en_US=mug&de_DE=Tasse'),
                Result::withLocalizedValue('en_US=mug&de_DE=Tasse'),
                Result::withoutValue(Reason::ValueNotFound),
            ],
        );
        $reader = $this->reader($source);
        $tags = [
            self::tag('acme/a', 'p'),
            self::tag('acme/a', 'q'),
            self::tag('acme/a', 'r'),
        ];
        $results = static fn(string $locale): ?array => $reader->results(
            $tags,
            new Context(
                new PageLocale(
                    Locale::fromIdentifier($locale),
                    isLoadedByWordPress: false,
                ),
            ),
        );

        self::assertEquals(
            [
                Result::withValue('Tasse'),
                Result::withLocalizedValue('en_US=mug&de_DE=Tasse'),
                Result::withoutValue(Reason::ValueNotFound),
            ],
            $results('de-DE'),
        );
        self::assertEquals(
            Result::withValue('mug'),
            $results('en-US')[0] ?? null,
        );
    }

    #[Test]
    public function keepsATextLocalizedOnceItsPlaceholdersHaveTheirValues(): void
    {
        $this->placeholderReplacer->values = ['placeholder' => '12'];
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [
                Result::withLocalizedValue('a placeholder'),
            ],
        );

        $results = $this->reader($source)->results([self::tag('acme/a', 'x')]);

        self::assertEquals([Result::withLocalizedValue('a 12')], $results);
    }

    /**
     * the value of a tag in the text may change after the read,
     * so the text is remembered with its placeholders
     */
    #[Test]
    public function putsTheValuesIntoARememberedTextAtEachRead(): void
    {
        $this->placeholderReplacer->values = ['placeholder' => '12'];
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static fn(): array => [Result::withValue('title placeholder')],
        );
        $reader = $this->reader($source);
        $reader->results([self::tag('acme/a', 'p')]);
        $this->placeholderReplacer->values = ['placeholder' => '13'];

        $results = $reader->results([self::tag('acme/a', 'p')]);

        self::assertSame(['title 13'], self::values($results));
        self::assertCount(1, $source->lookups);
    }

    /**
     * the parts of a page may read one tag, each in a fiber of its own:
     * a read that waits is not around the one that runs meanwhile
     */
    #[Test]
    public function readsATagBesideItsReadThatWaitsInAnotherFiber(): void
    {
        $tag = self::tag('acme/a', 'p');
        $reader = $this->reader(new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static function (): array {
                if (\Fiber::getCurrent() !== null) {
                    \Fiber::suspend();
                }

                return [Result::withValue('a')];
            },
        ));
        $waiting = new \Fiber(
            static fn(): array => self::values($reader->results([$tag])),
        );
        $waiting->start();

        $beside = self::values($reader->results([$tag]));
        $waiting->resume();

        self::assertSame(['a'], $beside);
        self::assertSame(['a'], $waiting->getReturn());
        self::assertSame([], $this->failureReports->failures);
    }

    /**
     * the changes that the code of a source announces while it reads,
     * each with how often two reads of the tag ask the source
     * and what the second one shows
     *
     * @return iterable<string, array{list<ArgumentSet>|null, int, string}>
     */
    public static function changesDuringARead(): iterable
    {
        yield 'of the value' => [[new ArgumentSet(['key' => 'p'])], 2, 'new'];
        yield 'of every value of the source' => [null, 2, 'new'];
        yield 'of another value' => [
            [new ArgumentSet(['key' => 'q'])],
            1,
            'old',
        ];
    }

    /**
     * a source that changes what it reads announces that,
     * and its answer may be older than the change
     *
     * @param list<ArgumentSet>|null $changed
     */
    #[Test]
    #[DataProvider('changesDuringARead')]
    public function readsAnewAValueThatChangedDuringItsRead(
        ?array $changed,
        int $lookupCount,
        string $value,
    ): void {
        /** @var Reader|null $reader */
        $reader = null;
        $stored = 'old';
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static function () use (&$reader, &$stored, $changed): array {
                $read = $stored;

                if ($stored === 'old') {
                    $stored = 'new';
                    self::assertInstanceOf(Reader::class, $reader);
                    $reader->invalidate('acme/a', $changed);
                }

                return [Result::withValue($read)];
            },
        );
        $reader = $this->reader($source);
        $tags = [self::tag('acme/a', 'p')];
        $reader->results($tags);

        $results = $reader->results($tags);

        self::assertSame([$value], self::values($results));
        self::assertCount($lookupCount, $source->lookups);
    }

    /**
     * a read that waits in a fiber may end after a change of its value
     * and after a read of the new one
     */
    #[Test]
    public function keepsTheNewValueWhenAReadOfTheOldOneEndsLater(): void
    {
        $tags = [self::tag('acme/a', 'p')];
        $stored = 'old';
        $reader = $this->reader(new SourceSpy(
            'acme/a',
            static fn(): array => [],
            static function () use (&$stored): array {
                $read = $stored;

                if (\Fiber::getCurrent() !== null) {
                    \Fiber::suspend();
                }

                return [Result::withValue($read)];
            },
        ));
        $waiting = new \Fiber(
            static fn(): array => self::values($reader->results($tags)),
        );
        $waiting->start();
        $stored = 'new';
        $reader->invalidate('acme/a', null);
        $reader->results($tags);

        $waiting->resume();

        self::assertSame(['old'], $waiting->getReturn());
        self::assertSame(['new'], self::values($reader->results($tags)));
    }

    /**
     * a source may flush the cache of WordPress while it reads,
     * as an import between the parts of its work does
     */
    #[Test]
    public function readsAnewAValueWhoseReadTheFlushOfTheCacheInterrupted(): void
    {
        $source = new SourceSpy(
            'acme/a',
            static fn(): array => [],
            function (): array {
                $this->runtimeCache->lastFlushTime = '0.5 2';

                return [Result::withValue('a')];
            },
        );
        $reader = $this->reader($source);
        $tags = [self::tag('acme/a', 'p')];

        $reader->results($tags);
        $reader->results($tags);
        $reader->results($tags);

        self::assertCount(2, $source->lookups);
    }

    #[Test]
    public function readsTheQueuedTagsWithTheNextReadAndGivesTheAskedResults(
    ): void {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $holder = new \stdClass();
        $reader->queue(
            [$holder],
            static fn(): array => [self::tag('acme/a', 'queued')],
        );

        $results = $reader->results([self::tag('acme/a', 'asked')]);
        $reader->results([self::tag('acme/a', 'later')]);

        self::assertSame(['key=asked'], self::values($results));
        self::assertSame(
            [['asked', 'queued'], ['later']],
            self::askedKeys($source),
        );
    }

    #[Test]
    public function passesOverTheQueuedTagsOfAnObjectThatNothingHolds(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $reader->queue(
            [new \stdClass()],
            static fn(): array => [self::tag('acme/a', 'queued')],
        );

        $reader->results([self::tag('acme/a', 'asked')]);

        self::assertSame([['asked']], self::askedKeys($source));
    }

    #[Test]
    public function readsTheQueuedTagsOnTheSiteThatQueuedThem(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $holder = new \stdClass();
        $reader->queue(
            [$holder],
            static fn(): array => [self::tag('acme/a', 'queued')],
        );
        $this->sites->currentId = 2;

        $reader->results([self::tag('acme/a', 'elsewhere')]);
        $this->sites->currentId = 1;
        $reader->results([self::tag('acme/a', 'here')]);

        self::assertSame(
            [['elsewhere'], ['here', 'queued']],
            self::askedKeys($source),
        );
    }

    /**
     * the queued tags take the context of the current request,
     * which a read for a given context does not use
     */
    #[Test]
    public function leavesTheQueuedTagsToAReadForTheCurrentRequest(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $holder = new \stdClass();
        $reader->queue(
            [$holder],
            static fn(): array => [self::tag('acme/a', 'queued')],
        );

        $reader->results(
            [self::tag('acme/a', 'checked')],
            new Context(
                new PageLocale(
                    Locale::fromIdentifier('de-DE'),
                    isLoadedByWordPress: false,
                ),
            ),
        );
        $reader->results([self::tag('acme/a', 'shown')]);

        self::assertSame(
            [['checked'], ['shown', 'queued']],
            self::askedKeys($source),
        );
    }

    #[Test]
    public function keepsTheQueuedTagsUntilSourcesMayBeRead(): void
    {
        $source = SourceSpy::echoing('acme/a');
        $reader = $this->reader($source);
        $holder = new \stdClass();
        $reader->queue(
            [$holder],
            static fn(): array => [self::tag('acme/a', 'queued')],
        );
        $this->lifecycle->hasCompletedInit = false;

        $reader->results([self::tag('acme/a', 'early')]);
        $this->lifecycle->hasCompletedInit = true;
        $reader->results([self::tag('acme/a', 'asked')]);

        self::assertSame([['asked', 'queued']], self::askedKeys($source));
    }

    private function register(Source ...$sources): void
    {
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($sources): void {
            foreach ($sources as $source) {
                $registry->registerSource($source);
            }
        };
    }

    private function reader(Source ...$sources): Reader
    {
        $this->register(...$sources);
        $registeredEntries = new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            [],
        );

        return new Reader(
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
                $this->placeholderReplacer,
            ),
            new DeterminePageLocale(
                new Plugins([], Extensions::calls()),
                new SiteLocales(
                    new Plugins([], Extensions::calls()),
                    $this->coreTranslations,
                    $this->localeHooks,
                    $this->localeWrongUseReports,
                    $this->sites,
                ),
                new CoreLocale($this->coreTranslations),
                $this->localeHooks,
                $this->localeWrongUseReports,
                $this->sites,
            ),
            new Plugins($this->translationPlugins, Extensions::calls()),
            $this->sites,
            $this->failureReports,
            $this->placeholderReplacer,
            $this->runtimeCache,
        );
    }

    /**
     * a self-closing tag that gives the source the argument `key`
     */
    private static function tag(string $source, string $key): Tag
    {
        return new Tag(
            "((zminna source={$source} key={$key} /))",
            $source,
            ['key' => $key],
            false,
        );
    }

    /**
     * the value of the argument `key` of each argument set of each lookup
     *
     * @return list<list<string|null>>
     */
    private static function askedKeys(SourceSpy $source): array
    {
        return array_map(
            static fn(array $argumentSets): array => array_map(
                static fn(array $arguments): ?string
                    => $arguments['key'] ?? null,
                $argumentSets,
            ),
            $source->askedArguments(),
        );
    }

    /**
     * @param list<Result>|null $results
     *
     * @return list<string|null>
     */
    private static function values(?array $results): array
    {
        self::assertNotNull($results);

        return array_map(
            static fn(Result $result): ?string => $result->value(),
            $results,
        );
    }

    /**
     * @param list<Result>|null $results
     *
     * @return list<Reason|null>
     */
    private static function reasons(?array $results): array
    {
        self::assertNotNull($results);

        return array_map(
            static fn(Result $result): ?Reason => $result->reason(),
            $results,
        );
    }
}
