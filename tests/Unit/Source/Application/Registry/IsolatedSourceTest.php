<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application\Registry;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Application\Describable;
use Polunich\Zminna\Source\Application\Registry\IsolatedSource;
use Polunich\Zminna\Source\Application\Searchable;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;
use Polunich\Zminna\Source\Domain\Lookup\Lookup;
use Polunich\Zminna\Source\Domain\Lookup\Result;
use Polunich\Zminna\Tests\Extensions;
use Polunich\Zminna\Tests\Unit\Shared\Application\ExtensionCallStack;
use Polunich\Zminna\Tests\Unit\Source\Application\SearchableSourceSpy;
use Polunich\Zminna\Tests\Unit\Source\Application\SourceSpy;

final class IsolatedSourceTest extends TestCase
{
    #[Test]
    public function givesTheNameAndTheRequestDataKeysOfTheSource(): void
    {
        $isolated = new IsolatedSource(
            SourceSpy::echoing('acme/price', ['currency']),
            Extensions::calls(),
        );

        self::assertSame('acme/price', $isolated->name());
        self::assertSame(['currency'], $isolated->requestDataKeys());
    }

    #[Test]
    public function givesTheResultsOfTheSourceForTheLookup(): void
    {
        $results = [Result::withValue('5')];
        $source = new SourceSpy(
            'acme/price',
            static fn(): array => [],
            static fn(): array => $results,
        );
        $lookup = new Lookup([new ArgumentSet(['id' => '7'])]);

        $given = (new IsolatedSource($source, Extensions::calls()))
            ->results($lookup);

        self::assertSame($results, $given);
        self::assertSame([$lookup], $source->lookups);
    }

    #[Test]
    public function givesTheDescriptionOfASourceThatDescribesItself(): void
    {
        $description = new Description('price');
        $source = new SearchableSourceSpy(
            'acme/price',
            static fn(): Description => $description,
            static fn(): array => [],
        );

        self::assertSame(
            $description,
            (new IsolatedSource($source, Extensions::calls()))->description(),
        );
    }

    #[Test]
    public function givesNoDescriptionOfASourceThatDoesNotDescribeItself(
    ): void {
        $isolated = new IsolatedSource(
            SourceSpy::echoing('acme/price'),
            Extensions::calls(),
        );

        self::assertNull($isolated->description());
    }

    #[Test]
    public function givesTheSuggestionsOfASourceThatSearches(): void
    {
        $choices = [new Choice('7', 'Opera')];
        $source = new SearchableSourceSpy(
            'acme/price',
            static fn(): Description => new Description('price'),
            static fn(): array => $choices,
        );
        $search = new Search('id', 'opera');
        $isolated = new IsolatedSource($source, Extensions::calls());

        $given = $isolated->suggestions($search);

        self::assertTrue($isolated->isSearchable());
        self::assertSame($choices, $given);
        self::assertSame([$search], $source->searches);
    }

    #[Test]
    public function givesNoSuggestionsOfASourceThatDoesNotSearch(): void
    {
        $isolated = new IsolatedSource(
            SourceSpy::echoing('acme/price'),
            Extensions::calls(),
        );

        self::assertFalse($isolated->isSearchable());
        self::assertNull($isolated->suggestions(new Search('id', 'opera')));
    }

    #[Test]
    public function namesTheSourceByItsType(): void
    {
        $isolated = new IsolatedSource(
            SourceSpy::echoing('acme/price'),
            Extensions::calls(),
        );

        self::assertSame(SourceSpy::class, $isolated->type());
    }

    /**
     * each call to a source
     *
     * @return iterable<string, array{\Closure(IsolatedSource): mixed}>
     */
    public static function calls(): iterable
    {
        yield 'name' => [
            static fn(IsolatedSource $source): string => $source->name(),
        ];
        yield 'request data keys' => [
            static fn(IsolatedSource $source): array
                => $source->requestDataKeys(),
        ];
        yield 'results' => [
            static fn(IsolatedSource $source): array
                => $source->results(new Lookup([])),
        ];
        yield 'description' => [
            static fn(IsolatedSource $source): ?Description
                => $source->description(),
        ];
        yield 'suggestions' => [
            static fn(IsolatedSource $source): ?array
                => $source->suggestions(new Search('id', 'opera')),
        ];
    }

    /**
     * @param \Closure(IsolatedSource): mixed $call
     */
    #[Test]
    #[DataProvider('calls')]
    public function throwsWhatTheSourceThrows(\Closure $call): void
    {
        $thrown = new \RuntimeException('no database.');
        $isolated = new IsolatedSource(
            self::sourceThatRuns(
                static fn() => throw $thrown,
            ),
            Extensions::calls(),
        );

        try {
            $call($isolated);
            self::fail('the call threw nothing.');
        } catch (\RuntimeException $caught) {
            self::assertSame($thrown, $caught);
        }
    }

    /**
     * the call stack tells the code that reads it
     * that a text made meanwhile goes into an answer of the source
     *
     * @param \Closure(IsolatedSource): mixed $call
     */
    #[Test]
    #[DataProvider('calls')]
    public function asksTheSourceInACallThatTheCallStackShows(
        \Closure $call,
    ): void {
        $shown = [];
        $isolated = new IsolatedSource(
            self::sourceThatRuns(
                static function () use (&$shown): void {
                    $shown[] = ExtensionCallStack::showsACall();
                },
            ),
            Extensions::calls(),
        );

        $call($isolated);

        self::assertSame([true], $shown);
    }

    /**
     * a source that describes itself and searches,
     * and runs the closure whenever it is asked
     *
     * @param \Closure(): void $whenAsked
     */
    private static function sourceThatRuns(\Closure $whenAsked): Source
    {
        return new class ($whenAsked) implements
            Source,
            Describable,
            Searchable {
            /**
             * @param \Closure(): void $whenAsked
             */
            public function __construct(
                private readonly \Closure $whenAsked,
            ) {}

            public function name(): string
            {
                ($this->whenAsked)();

                return 'acme/price';
            }

            public function requestDataKeys(): array
            {
                ($this->whenAsked)();

                return [];
            }

            public function results(Lookup $lookup): array
            {
                ($this->whenAsked)();

                return [];
            }

            public function description(): Description
            {
                ($this->whenAsked)();

                return new Description('price');
            }

            public function suggestions(Search $search): array
            {
                ($this->whenAsked)();

                return [];
            }
        };
    }
}
