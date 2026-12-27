<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Interactivity;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityTexts;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Domain\JsonPath\Query;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;
use Polunich\Zminna\Tests\Unit\Replacement\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Shared\Application\LifecycleStub;

final class InteractivityTextsTest extends TestCase
{
    private LifecycleStub $lifecycle;

    private HooksSpy $hooks;

    private WrongUseReportsSpy $wrongUseReports;

    private InteractivityTexts $interactivityTexts;

    protected function setUp(): void
    {
        $this->lifecycle = new LifecycleStub();
        $this->hooks = new HooksSpy();
        $this->wrongUseReports = new WrongUseReportsSpy();
        $this->interactivityTexts = new InteractivityTexts(
            $this->lifecycle,
            $this->hooks,
            $this->wrongUseReports,
        );
    }

    #[Test]
    public function givesTheDefaultToTheFilterAndTakesItsAnswer(): void
    {
        $this->hooks->interactivityTexts = [
            'my/slider' => ['$.state.slides.*.caption', "\$['config'].label"],
        ];

        $queries = $this->interactivityTexts->queries();

        self::assertEquals(
            [
                'my/slider' => [
                    self::query('$.state.slides.*.caption'),
                    self::query("\$['config'].label"),
                ],
            ],
            $queries,
        );
        self::assertSame(
            [InteractivityTexts::DEFAULT_QUERIES],
            $this->hooks->interactivityTextsArguments,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function givesTheQueriesOfTheDefaultWhereNoCallbackChangesThem(): void
    {
        $queries = $this->interactivityTexts->queries();

        self::assertEquals(
            array_map(
                static fn(array $queries): array
                    => array_map(self::query(...), $queries),
                InteractivityTexts::DEFAULT_QUERIES,
            ),
            $queries,
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    #[Test]
    public function takesOneQueryInPlaceOfAListOfThem(): void
    {
        $this->hooks->interactivityTexts = ['my/slider' => '$.state.caption'];

        self::assertEquals(
            ['my/slider' => [self::query('$.state.caption')]],
            $this->interactivityTexts->queries(),
        );
    }

    #[Test]
    public function readsTheFilterOnceInARequest(): void
    {
        $this->interactivityTexts->queries();
        $this->hooks->interactivityTexts = ['my/slider' => '$.state.caption'];

        $queries = $this->interactivityTexts->queries();

        self::assertSame(['core/image', 'core/playlist'], array_keys($queries));
        self::assertCount(1, $this->hooks->interactivityTextsArguments);
    }

    /**
     * a plugin or the theme adds its callback later,
     * which names the texts of the rest of the request
     */
    #[Test]
    public function keepsNoReadBeforeTheActionInit(): void
    {
        $this->lifecycle->hasCompletedInit = false;
        $this->interactivityTexts->queries();
        $this->hooks->interactivityTexts = ['my/slider' => '$.state.caption'];

        $queries = $this->interactivityTexts->queries();

        self::assertSame(['my/slider'], array_keys($queries));
        self::assertCount(2, $this->hooks->interactivityTextsArguments);
    }

    /**
     * a callback of the filter may render a block,
     * whose data is read by the queries
     */
    #[Test]
    public function givesTheDefaultToACallbackOfTheFilter(): void
    {
        $interactivityTexts = $this->interactivityTexts;
        $inside = null;
        $this->hooks->interactivityTexts = static function () use (
            $interactivityTexts,
            &$inside,
        ): array {
            $inside = $interactivityTexts->queries();

            return ['my/slider' => '$.state.caption'];
        };

        $queries = $interactivityTexts->queries();

        self::assertIsArray($inside);
        self::assertSame(['core/image', 'core/playlist'], array_keys($inside));
        self::assertSame(['my/slider'], array_keys($queries));
        self::assertCount(1, $this->hooks->interactivityTextsArguments);
    }

    #[Test]
    public function asksTheFilterAgainAfterACallbackThrew(): void
    {
        $thrown = new \RuntimeException('no database.');
        $this->hooks->interactivityTexts = static fn() => throw $thrown;

        try {
            $this->interactivityTexts->queries();
            self::fail('the read threw nothing.');
        } catch (\RuntimeException $caught) {
            self::assertSame($thrown, $caught);
        }

        $this->hooks->interactivityTexts = ['my/slider' => '$.state.caption'];

        self::assertSame(
            ['my/slider'],
            array_keys($this->interactivityTexts->queries()),
        );
    }

    /**
     * a part of a page may wait in a fiber while the filter answers:
     * the code that goes on meanwhile is no callback of the filter
     */
    #[Test]
    public function asksTheFilterBesideACallThatWaitsInAnotherFiber(): void
    {
        $this->hooks->interactivityTexts = static function (): array {
            if (\Fiber::getCurrent() !== null) {
                \Fiber::suspend();
            }

            return ['my/slider' => '$.state.caption'];
        };
        $interactivityTexts = $this->interactivityTexts;
        $waiting = new \Fiber(
            static fn(): array => array_keys($interactivityTexts->queries()),
        );
        $waiting->start();

        $beside = array_keys($interactivityTexts->queries());
        $waiting->resume();

        self::assertSame(['my/slider'], $beside);
        self::assertSame(['my/slider'], $waiting->getReturn());
    }

    #[Test]
    public function keepsTheDefaultAndReportsAFilterThatReturnsNoArray(): void
    {
        $this->hooks->interactivityTexts = '$.state.caption';

        $queries = $this->interactivityTexts->queries();

        self::assertSame(['core/image', 'core/playlist'], array_keys($queries));
        self::assertSame(
            [[
                InteractivityTexts::class . '::filtered',
                WrongUse::NonArrayInteractivityTexts,
                ['string'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * what selects no string of a store, and what the report names
     *
     * @return iterable<string, array{mixed, string}>
     */
    public static function wrongQueries(): iterable
    {
        yield 'no string' => [7, 'int'];
        yield 'a query that is not well-formed' => ['$.state.', '$.state.'];
        yield 'a query with a filter' => [
            '$.state.items[?@.shown].title',
            '$.state.items[?@.shown].title',
        ];
        yield 'the root' => ['$', '$'];
        yield 'another member of the root' => [
            '$.other.title',
            '$.other.title',
        ];
        yield 'a member whose name begins like a part' => [
            '$.stateful.title',
            '$.stateful.title',
        ];
        yield 'a member of every part' => ['$.*.title', '$.*.title'];
        yield 'another member of the root in brackets' => [
            "\$['other'].title",
            "\$['other'].title",
        ];
        yield 'another member of the root beside a part' => [
            "\$['state','other'].title",
            "\$['state','other'].title",
        ];
        yield 'the name of a part at any depth' => ['$..state', '$..state'];
        yield 'an index of the root' => ['$[0].title', '$[0].title'];
    }

    #[Test]
    #[DataProvider('wrongQueries')]
    public function leavesOutAndReportsWhatSelectsNoStringOfAStore(
        mixed $query,
        string $reported,
    ): void {
        $this->hooks->interactivityTexts = [
            'my/slider' => [$query, '$.state.caption'],
        ];

        $queries = $this->interactivityTexts->queries();

        self::assertEquals(
            ['my/slider' => [self::query('$.state.caption')]],
            $queries,
        );
        self::assertSame(
            [[
                InteractivityTexts::class . '::parsed',
                WrongUse::InvalidInteractivityTextsEntry,
                ['my/slider', $reported],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    /**
     * a part of a store, by each way to write its name
     *
     * @return iterable<string, array{string}>
     */
    public static function parts(): iterable
    {
        yield 'the state' => ['$.state.title'];
        yield 'the configuration' => ['$.config.title'];
        yield 'a context' => ['$.context.title'];
        yield 'in single quotes' => ["\$['state'].title"];
        yield 'in double quotes' => ['$["config"].title'];
        yield 'with an index after it' => ['$.state[0]'];
        yield 'with blank space in the brackets' => ["\$[ 'state' ].title"];
        yield 'with blank space before the dot' => ['$ .state.title'];
        yield 'with a name at any depth after it' => ['$.state..title'];
        yield 'with an escape' => ["\$['\\u0073tate'].title"];
        yield 'beside another part' => ["\$['state','config'].title"];
    }

    #[Test]
    #[DataProvider('parts')]
    public function takesAQueryThatStartsAtAPartOfAStore(string $query): void
    {
        $this->hooks->interactivityTexts = ['my/slider' => [$query]];

        self::assertEquals(
            ['my/slider' => [self::query($query)]],
            $this->interactivityTexts->queries(),
        );
        self::assertSame([], $this->wrongUseReports->wrongUses);
    }

    /**
     * a list of queries without the namespace of their store
     * selects the texts of no store
     */
    #[Test]
    public function leavesOutAndReportsAQueryWithoutItsStore(): void
    {
        $this->hooks->interactivityTexts = ['$.state.caption'];

        $queries = $this->interactivityTexts->queries();

        self::assertSame([], $queries);
        self::assertSame(
            [[
                InteractivityTexts::class . '::parsed',
                WrongUse::InvalidInteractivityTextsEntry,
                ['0', '$.state.caption'],
            ]],
            $this->wrongUseReports->wrongUses,
        );
    }

    private static function query(string $query): Query
    {
        $path = QueryParser::parse($query);
        self::assertNotNull($path);

        return $path;
    }
}
