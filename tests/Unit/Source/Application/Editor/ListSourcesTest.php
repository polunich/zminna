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
use Polunich\Zminna\Source\Application\Editor\ListSources;
use Polunich\Zminna\Source\Application\Reading\FormatResult;
use Polunich\Zminna\Source\Application\Reading\Reader;
use Polunich\Zminna\Source\Application\Reading\RequestData;
use Polunich\Zminna\Source\Application\Registry\FormatterDeclarations;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\RegisteredSource;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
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
use Polunich\Zminna\Tests\Unit\Source\Application\SearchableSourceSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SourceSpy;

final class ListSourcesTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private ServedRequestStub $servedRequest;

    private CoreTranslationsSpy $coreTranslations;

    private LocaleHooksSpy $localeHooks;

    private LocaleWrongUseReportsSpy $localeWrongUseReports;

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
        $this->notification = new Notification();
    }

    /**
     * each source in the order of its registration, with what it describes,
     * the keys of its request data and whether it searches
     */
    #[Test]
    public function listsEverySourceWithWhatAnEditorNeeds(): void
    {
        $description = new Description(
            'events',
            [new Parameter('id', 'event')],
        );

        $sources = $this->list(
            SourceSpy::echoing('acme/pets', ['status']),
            new SearchableSourceSpy(
                'acme/events',
                static fn(): Description => $description,
                static fn(): array => [],
            ),
        );

        self::assertEquals(
            [
                new RegisteredSource('acme/pets', null, ['status'], false),
                new RegisteredSource(
                    'acme/events',
                    $description,
                    ['currency'],
                    true,
                ),
            ],
            $sources,
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    /**
     * its tags have no value, so an editor gets no source to offer
     */
    #[Test]
    public function leavesOutASourceWhoseKeysFail(): void
    {
        $sources = $this->list(
            new SourceSpy(
                'acme/pets',
                static fn(): array => [5],
                static fn(Lookup $lookup): array => [],
            ),
            SourceSpy::echoing('acme/venues'),
        );

        self::assertEquals(
            [new RegisteredSource('acme/venues', null, [], false)],
            $sources,
        );
        self::assertSame(
            [Failure::SourceGaveWrongKeys],
            array_column($this->failureReports->failures, 1),
        );
    }

    #[Test]
    public function listsWithoutADescriptionASourceWhoseDescriptionThrows(
    ): void {
        $sources = $this->list(
            new SearchableSourceSpy(
                'acme/events',
                static fn(): never => throw new \RuntimeException('broken.'),
                static fn(): array => [],
            ),
        );

        self::assertEquals(
            [new RegisteredSource('acme/events', null, ['currency'], true)],
            $sources,
        );
        self::assertSame(
            [[
                SearchableSourceSpy::class . '::description',
                Failure::SourceThrewInDescription,
                ['RuntimeException', 'broken.'],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function reservedNames(): iterable
    {
        yield 'source' => ['source'];
        yield 'formatter' => ['format'];
        yield 'argument of a formatter' => ['format_pattern'];
    }

    /**
     * an editor would offer an argument that no tag gives to the source
     */
    #[Test]
    #[DataProvider('reservedNames')]
    public function listsWithoutADescriptionASourceThatDescribesAReservedName(
        string $name,
    ): void {
        $sources = $this->list(
            new SearchableSourceSpy(
                'acme/events',
                static fn(): Description => new Description(
                    'events',
                    [new Parameter('id', 'event'), new Parameter($name, 'a')],
                ),
                static fn(): array => [],
            ),
        );

        self::assertEquals(
            [new RegisteredSource('acme/events', null, ['currency'], true)],
            $sources,
        );
        self::assertSame(
            [[
                SearchableSourceSpy::class . '::description',
                Failure::SourceDescribedReservedParameter,
                [$name],
            ]],
            $this->failureReports->failures,
        );
    }

    #[Test]
    public function listsNothingBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;

        self::assertSame([], $this->list(SourceSpy::echoing('acme/pets')));
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $this->notification->wrongUses(),
        );
    }

    /**
     * what the use case lists once the sources are registered
     *
     * @return list<RegisteredSource>
     */
    private function list(Source ...$sources): array
    {
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($sources): void {
            foreach ($sources as $source) {
                $registry->registerSource($source);
            }
        };
        $registeredEntries = new RegisteredEntries(
            $this->lifecycle,
            $this->hooks,
            Extensions::calls(),
            $this->wrongUseReports,
            $this->failureReports,
            [],
        );
        $reader = new Reader(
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

        return (new ListSources(
            $registeredEntries,
            $reader,
            $this->lifecycle,
            $this->failureReports,
        ))(
            $this->notification,
        );
    }
}
