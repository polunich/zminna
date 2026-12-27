<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Editor;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Editor\SearchSuggestions;
use Polunich\Zminna\Source\Application\Registry\RegisteredEntries;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\Notification;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;
use Polunich\Zminna\Tests\Unit\Source\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\FailureReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SearchableSourceSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SourceSpy;

final class SearchSuggestionsTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private FailureReportsSpy $failureReports;

    private Notification $notification;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->failureReports = new FailureReportsSpy();
        $this->notification = new Notification();
    }

    #[Test]
    public function givesTheSuggestionsOfASourceThatSearches(): void
    {
        $suggestions = [
            new Choice('10', 'Dubai Opera'),
            new Choice('11', 'Opera'),
        ];
        $source = self::searching(static fn(): array => $suggestions);
        $search = new Search('id', 'opera', 2);

        self::assertSame($suggestions, $this->search($search, $source));
        self::assertSame([$search], $source->searches);
        self::assertSame([], $this->notification->wrongUses());
        self::assertSame([], $this->failureReports->failures);
    }

    #[Test]
    public function givesNoSuggestionsOfASourceThatDoesNotSearch(): void
    {
        self::assertSame(
            [],
            $this->search(
                new Search('id', 'opera'),
                SourceSpy::echoing('acme/events'),
            ),
        );
        self::assertSame([], $this->notification->wrongUses());
    }

    #[Test]
    public function refusesASourceThatIsNotRegistered(): void
    {
        $suggestions = ($this->searchSuggestions())(
            'acme/places',
            new Search('id', 'opera'),
            $this->notification,
        );

        self::assertSame([], $suggestions);
        self::assertSame(
            [[WrongUse::SourceNotRegistered, ['acme/places']]],
            $this->notification->wrongUses(),
        );
    }

    #[Test]
    public function refusesASearchBeforeInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;
        $source = self::searching(
            static fn(): array => [new Choice('10', 'Dubai Opera')],
        );

        self::assertSame([], $this->search(new Search('id', 'o'), $source));
        self::assertSame(
            [[WrongUse::EarlyRead, []]],
            $this->notification->wrongUses(),
        );
        self::assertSame([], $source->searches);
    }

    #[Test]
    public function givesNoSuggestionsOfASourceThatThrows(): void
    {
        $source = self::searching(
            static fn(): never => throw new \RuntimeException('offline.'),
        );

        self::assertSame([], $this->search(new Search('id', 'o'), $source));
        self::assertSame(
            [[
                SearchableSourceSpy::class . '::suggestions',
                Failure::SourceThrewInSearch,
                ['RuntimeException', 'offline.'],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * a source that filters its values with `array_filter()`
     * leaves gaps in the keys
     */
    #[Test]
    public function listsSuggestionsGivenUnderAnyKeys(): void
    {
        $choice = new Choice('10', 'Dubai Opera');
        $source = self::searching(static fn(): array => [3 => $choice]);

        self::assertSame(
            [$choice],
            $this->search(new Search('id', 'opera'), $source),
        );
        self::assertSame([], $this->failureReports->failures);
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function wrongSuggestions(): iterable
    {
        yield 'more than the count' => [[
            new Choice('10', 'Dubai Opera'),
            new Choice('11', 'Opera'),
        ]];
        yield 'no choice' => [['10']];
    }

    /**
     * @param array<mixed> $suggestions
     */
    #[Test]
    #[DataProvider('wrongSuggestions')]
    public function givesNoSuggestionsThatBreakTheContract(
        array $suggestions,
    ): void {
        $source = self::searching(static fn(): array => $suggestions);

        self::assertSame([], $this->search(new Search('id', 'o', 1), $source));
        self::assertSame(
            [[
                SearchableSourceSpy::class . '::suggestions',
                Failure::SourceGaveWrongSuggestions,
                ['1'],
            ]],
            $this->failureReports->failures,
        );
    }

    /**
     * the suggestions that the source gives for the search,
     * with the source registered as `acme/events`
     *
     * @return list<Choice>
     */
    private function search(Search $search, Source $source): array
    {
        $this->hooks->listeners[] = static function (
            Registry $registry,
        ) use ($source): void {
            $registry->registerSource($source);
        };

        return ($this->searchSuggestions())(
            'acme/events',
            $search,
            $this->notification,
        );
    }

    private function searchSuggestions(): SearchSuggestions
    {
        return new SearchSuggestions(
            new RegisteredEntries(
                $this->lifecycle,
                $this->hooks,
                Extensions::calls(),
                $this->wrongUseReports,
                $this->failureReports,
                [],
            ),
            $this->lifecycle,
            $this->failureReports,
        );
    }

    /**
     * a source `acme/events` that searches as the closure answers
     *
     * @param \Closure(Search): array<mixed> $suggestions
     */
    private static function searching(\Closure $suggestions): SearchableSourceSpy
    {
        return new SearchableSourceSpy(
            'acme/events',
            static fn(): Description => new Description('events'),
            $suggestions,
        );
    }
}
