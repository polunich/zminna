<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\ValueChange;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Application\CoreLocale;
use Polunich\Zminna\Locale\Application\DeterminePageLocale;
use Polunich\Zminna\Locale\Application\SiteLocales;
use Polunich\Zminna\Locale\Application\TranslationPlugin\Plugins;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\ValueChange\AnnounceChange;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Tag\Domain\Tag;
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

final class AnnounceChangeTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private ServedRequestStub $servedRequest;

    private CoreTranslationsSpy $coreTranslations;

    private LocaleHooksSpy $localeHooks;

    private LocaleWrongUseReportsSpy $localeWrongUseReports;

    private SourceSpy $source;

    private Reader $reader;

    /**
     * the tags of the keys `p` and `q`, read once before each test
     *
     * @var list<Tag>
     */
    private array $tags;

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
        $this->source = SourceSpy::echoing('acme/a');
        $source = $this->source;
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
        $this->reader = new Reader(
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
                new Plugins([], Extensions::calls()),
                new SiteLocales(
                    new Plugins([], Extensions::calls()),
                    $this->coreTranslations,
                    $this->localeHooks,
                    $this->localeWrongUseReports,
                    new SitesStub(),
                ),
                new CoreLocale($this->coreTranslations),
                $this->localeHooks,
                $this->localeWrongUseReports,
                new SitesStub(),
            ),
            new Plugins([], Extensions::calls()),
            new SitesStub(),
            $this->failureReports,
            new PlaceholderReplacerFake(),
            new RuntimeCacheStub(),
        );
        $this->tags = [self::tag('p'), self::tag('q')];
        $this->reader->results($this->tags);
    }

    /**
     * a listener of the action reads the new values
     */
    #[Test]
    public function invalidatesTheChangedValuesBeforeItFiresTheAction(): void
    {
        $this->readWhereTheActionFires();
        $argumentSets = [new ArgumentSet(['key' => 'q'])];

        $notification = $this->announce('acme/a', $argumentSets);

        self::assertSame([['p', 'q'], ['q']], $this->askedKeys());
        self::assertSame(
            [['acme/a', $argumentSets]],
            $this->hooks->valuesChanged,
        );
        self::assertSame([], $notification->wrongUses());
    }

    #[Test]
    public function invalidatesEveryValueOfTheSourceForNull(): void
    {
        $this->readWhereTheActionFires();

        $this->announce('acme/a', null);

        self::assertSame([['p', 'q'], ['p', 'q']], $this->askedKeys());
        self::assertSame([['acme/a', null]], $this->hooks->valuesChanged);
    }

    /**
     * two sets are one where their arguments are equal as strings,
     * so `1` and `01` stay two
     */
    #[Test]
    public function firesEachArgumentSetOnce(): void
    {
        $this->announce('acme/a', [
            new ArgumentSet(['id' => '1']),
            new ArgumentSet(['id' => '01']),
            new ArgumentSet(['id' => '1']),
        ]);

        self::assertCount(1, $this->hooks->valuesChanged);
        self::assertSame(
            [['id' => '1'], ['id' => '01']],
            array_map(
                static fn(ArgumentSet $argumentSet): array
                    => $argumentSet->toArray(),
                $this->hooks->valuesChanged[0][1] ?? [],
            ),
        );
    }

    /**
     * `array_filter()` leaves gaps in the keys of a list
     */
    #[Test]
    public function announcesArgumentSetsGivenUnderAnyKeys(): void
    {
        $argumentSet = new ArgumentSet(['key' => 'q']);

        $notification = $this->announce(
            'acme/a',
            [3 => $argumentSet, 'q' => $argumentSet],
        );

        self::assertSame(
            [['acme/a', [$argumentSet]]],
            $this->hooks->valuesChanged,
        );
        self::assertSame([], $notification->wrongUses());
    }

    #[Test]
    public function announcesNothingForNoArgumentSets(): void
    {
        $notification = $this->announce('acme/a', []);
        $this->reader->results($this->tags);

        self::assertSame([['p', 'q']], $this->askedKeys());
        self::assertSame([], $this->hooks->valuesChanged);
        self::assertSame([], $notification->wrongUses());
    }

    /**
     * a built-in source has a name of one part
     */
    #[Test]
    public function announcesAChangeOfABuiltInSource(): void
    {
        $this->announce('post', null);

        self::assertSame([['post', null]], $this->hooks->valuesChanged);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesThatNoSourceMayHave(): iterable
    {
        yield 'an empty name' => [''];
        yield 'a registered name with capitals' => ['Acme/A'];
        yield 'a name of three parts' => ['acme/a/b'];
    }

    #[Test]
    #[DataProvider('namesThatNoSourceMayHave')]
    public function refusesANameThatNoSourceMayHave(string $name): void
    {
        $notification = $this->announce($name, null);
        $this->reader->results($this->tags);

        self::assertSame([['p', 'q']], $this->askedKeys());
        self::assertSame([], $this->hooks->valuesChanged);
        self::assertSame(
            [[WrongUse::InvalidSourceName, [$name]]],
            $notification->wrongUses(),
        );
    }

    /**
     * @return iterable<string, array{array<mixed>, list<list<string>>}>
     */
    public static function wrongArgumentSets(): iterable
    {
        yield 'an array in place of a set' => [
            [new ArgumentSet(['key' => 'q']), ['key' => 'p']],
            [['array', '1']],
        ];
        yield 'arguments in place of a list of sets' => [
            ['key' => 'p'],
            [['string', '"key"']],
        ];
        yield 'two wrong entries' => [
            ['key=p', null],
            [['string', '0'], ['null', '1']],
        ];
    }

    /**
     * a wrong entry refuses the whole change, the right sets as well,
     * and each wrong entry goes to the notification
     *
     * @param array<mixed> $argumentSets
     * @param list<list<string>> $reported
     */
    #[Test]
    #[DataProvider('wrongArgumentSets')]
    public function refusesArgumentSetsWithAWrongEntry(
        array $argumentSets,
        array $reported,
    ): void {
        $notification = $this->announce('acme/a', $argumentSets);
        $this->reader->results($this->tags);

        self::assertSame([['p', 'q']], $this->askedKeys());
        self::assertSame([], $this->hooks->valuesChanged);
        self::assertSame(
            array_map(
                static fn(array $arguments): array
                    => [WrongUse::InvalidArgumentSetsEntry, $arguments],
                $reported,
            ),
            $notification->wrongUses(),
        );
    }

    /**
     * makes a listener of the action read the tags again
     */
    private function readWhereTheActionFires(): void
    {
        $reader = $this->reader;
        $tags = $this->tags;
        $this->hooks->valuesChangedListener = static function () use (
            $reader,
            $tags,
        ): void {
            $reader->results($tags);
        };
    }

    /**
     * @param array<mixed>|null $argumentSets
     */
    private function announce(
        string $source,
        ?array $argumentSets,
    ): Notification {
        $notification = new Notification();
        (new AnnounceChange($this->reader, $this->hooks))(
            $source,
            $argumentSets,
            $notification,
        );

        return $notification;
    }

    /**
     * the keys that the source was asked for, call by call
     *
     * @return list<list<string|null>>
     */
    private function askedKeys(): array
    {
        return array_map(
            static fn(array $argumentSets): array => array_map(
                static fn(array $arguments): ?string
                    => $arguments['key'] ?? null,
                $argumentSets,
            ),
            $this->source->askedArguments(),
        );
    }

    /**
     * a self-closing tag that gives the source the argument `key`
     */
    private static function tag(string $key): Tag
    {
        return new Tag(
            "((zminna source=acme/a key={$key} /))",
            'acme/a',
            ['key' => $key],
            false,
        );
    }
}
