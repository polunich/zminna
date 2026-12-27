<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\HookCall;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\HookCall\OpenCalls;
use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCallsBuilder;
use Polunich\Zminna\Replacement\Domain\TagDisplay;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Tests\Unit\Replacement\Application\HooksSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\Report\WrongUseReportsSpy;
use Polunich\Zminna\Tests\Unit\Replacement\Application\TagDisplay\ServedRequestStub;

/**
 * each test describes the call stack at the moments
 * at which a `FilterCallback` runs or a text is rendered
 */
final class OpenCallsTest extends TestCase
{
    /**
     * the filters that end their calls, each with the kind of its text
     */
    private const FILTERS = [
        'the_content' => TextKind::Html,
        'the_title' => TextKind::Html,
        'the_excerpt' => TextKind::Html,
        'document_title' => TextKind::PlainText,
    ];

    private HookCallsFake $hookCalls;

    private ServedRequestStub $servedRequest;

    private HooksSpy $hooks;

    private OpenCalls $openCalls;

    /**
     * the first `FilterCallback` on each filter
     *
     * @var array<string, FilterCallback>
     */
    private array $starts = [];

    /**
     * the last `FilterCallback` on each filter
     *
     * @var array<string, FilterCallback>
     */
    private array $ends = [];

    /**
     * @var array<string, HookCallbacksFake>
     */
    private array $callbacks = [];

    protected function setUp(): void
    {
        $this->hookCalls = new HookCallsFake();
        $this->servedRequest = new ServedRequestStub();
        $this->hooks = new HooksSpy();
        $this->hooks->keepsTags = static fn(bool $byDefault): bool
            => $byDefault;
        $this->openCalls = new OpenCalls(
            $this->hookCalls,
            new Policy(
                $this->servedRequest,
                $this->hooks,
                new WrongUseReportsSpy(),
            ),
        );

        foreach (self::FILTERS as $filter => $textKind) {
            $this->starts[$filter] = self::filterCallback($filter, $textKind);
            $this->ends[$filter] = self::filterCallback($filter, $textKind);
            $this->callbacks[$filter] = new HookCallbacksFake(
                $this->starts[$filter],
                $this->ends[$filter],
            );
            $this->openCalls->endBy($this->ends[$filter]);
        }
    }

    #[Test]
    public function opensTheCallThatRunsItsFirstCallback(): void
    {
        $this->stand($this->call('the_content'));

        $this->openCalls->open($this->starts['the_content'], 3);

        $openCall = $this->openCalls->current($this->starts['the_content']);
        self::assertSame('the_content', $openCall?->hookName);
        self::assertSame(3, $openCall->siteId);
        self::assertSame(Destination::Page, $openCall->destination);
        self::assertSame(TagDisplay::Values, $openCall->tagDisplay);
        self::assertSame([], $openCall->enclosingCalls);
        self::assertSame(
            $openCall,
            $this->openCalls->current($this->ends['the_content']),
        );
    }

    /**
     * code may run a `FilterCallback` by hand:
     * outside every call, or in a call of another hook
     *
     * @return iterable<
     *     string,
     *     array{list<\Closure(RunningCallsBuilder): void>},
     * >
     */
    public static function stacksWithoutATitle(): iterable
    {
        yield 'no call' => [[]];
        yield 'a call of an action' => [[HookCallsFake::call('wp')]];
        yield 'a call of another filter' => [
            [HookCallsFake::call('the_content')],
        ];
    }

    /**
     * @param list<\Closure(RunningCallsBuilder): void> $stack
     */
    #[Test]
    #[DataProvider('stacksWithoutATitle')]
    public function opensNoCallOutsideACallOfTheFilter(array $stack): void
    {
        $this->stand(...$stack);

        $this->openCalls->open($this->starts['the_title'], 1);

        self::assertNull(
            $this->openCalls->current($this->starts['the_title']),
        );
        self::assertSame(
            'text',
            $this->close('the_title', 'text'),
        );
    }

    /**
     * WordPress runs a callback itself, with no function in between
     */
    #[Test]
    public function opensNoCallForACallbackThatCodeRunsByHand(): void
    {
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );

        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand($this->call('the_content'));

        self::assertNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    #[Test]
    public function keepsTheCallOpenAroundACallbackThatCodeRunsByHand(): void
    {
        $this->stand($this->call('the_content'));
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );

        $this->openCalls->open($this->starts['the_content'], 2);
        $closed = $this->close('the_content', 'text');
        $this->stand($this->call('the_content'));

        self::assertSame('text', $closed);
        self::assertSame(
            1,
            $this->openCalls->current($this->starts['the_content'])?->siteId,
        );
    }

    /**
     * code may run the callbacks of a filter without its name
     */
    #[Test]
    public function opensACallWithoutAName(): void
    {
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::call(null, $this->callbacks['the_title']),
        );

        $this->openCalls->open($this->starts['the_title'], 1);

        self::assertSame(
            'the_title',
            $this->openCalls->current($this->starts['the_title'])?->hookName,
        );
    }

    /**
     * other code may put a function of its own in place of each callback,
     * as one that measures the time of the callback
     */
    #[Test]
    public function opensTheCallThatRunsAFunctionInPlaceOfTheCallback(): void
    {
        $this->wrap('the_content');
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );

        $this->openCalls->open($this->starts['the_content'], 1);

        self::assertNotNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    /**
     * the function that stands in place of a callback
     * is at the same distance from each call of the filter that runs it
     */
    #[Test]
    public function tellsAReplacedCallbackThatCodeRunsByHandByItsDistance(): void
    {
        $this->wrap('the_content');
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
            HookCallsFake::functionOfOtherCode(),
        );

        self::assertNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    /**
     * code may run a replaced callback by hand
     * before WordPress runs it for the first time
     */
    #[Test]
    public function takesTheLeastDistanceOfAReplacedCallbackForItsCall(): void
    {
        $this->wrap('the_content');
        $byHand = [
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
            HookCallsFake::functionOfOtherCode(),
        ];
        $this->stand(...$byHand);
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand(...$byHand);

        self::assertNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    #[Test]
    public function measuresTheDistanceOfAnotherFunctionAnew(): void
    {
        $this->wrap('the_content');
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->wrap('the_content');
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
            HookCallsFake::functionOfOtherCode(),
        );

        self::assertNotNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    /**
     * other code may replace the callback that opens the call
     * and not the one that closes it
     */
    #[Test]
    public function closesTheCallFromACallbackCloserToIt(): void
    {
        $this->wrap('the_content');
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::functionOfOtherCode(),
        );
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand($this->call('the_content'));

        self::assertSame('TEXT', $this->close('the_content', 'text'));
    }

    #[Test]
    public function takesTheTextOfACallIntoTheOpenCallAroundIt(): void
    {
        $this->stand($this->call('the_content'));
        $this->openCalls->open($this->starts['the_content'], 1);
        $content = $this->openCalls->current($this->starts['the_content']);
        $this->stand($this->call('the_content'), $this->call('the_title'));

        $this->openCalls->open($this->starts['the_title'], 1);

        $title = $this->openCalls->current($this->starts['the_title']);
        self::assertSame(Destination::OpenCall, $title?->destination);
        self::assertSame([$content], $title->enclosingCalls);
        self::assertSame(
            Destination::OpenCall,
            $this->openCalls->destinationOf($this->starts['the_title']),
        );
    }

    /**
     * the calls of one hook share its callbacks
     */
    #[Test]
    public function opensCallsOfOneFilterOneInsideAnother(): void
    {
        $this->stand($this->call('the_content'));
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand($this->call('the_content'), $this->call('the_content'));
        $this->openCalls->open($this->starts['the_content'], 2);

        $inner = $this->openCalls->current($this->starts['the_content']);
        $this->close('the_content', 'text');
        $afterInner = $this->openCalls
            ->current($this->starts['the_content']);
        $this->stand($this->call('the_content'));

        self::assertSame(2, $inner?->siteId);
        self::assertNull($afterInner);
        self::assertSame(
            1,
            $this->openCalls->current($this->starts['the_content'])?->siteId,
        );
    }

    /**
     * what stands on the call stack,
     * and where a text of HTML and a plain one go that are rendered there
     *
     * @return iterable<string, array{
     *     \Closure(self): void,
     *     Destination,
     *     Destination,
     * }>
     */
    public static function states(): iterable
    {
        yield 'outside every call' => [
            static fn(self $test) => null,
            Destination::Page,
            Destination::Page,
        ];
        yield 'in a call of a hook that opens no call' => [
            static fn(self $test) => $test->stand(
                HookCallsFake::call('wp_footer'),
            ),
            Destination::Page,
            Destination::Page,
        ];
        yield 'in an open call' => [
            static fn(self $test) => $test->standInOpenCall(),
            Destination::OpenCall,
            Destination::OpenCall,
        ];
        yield 'in a block or a shortcode' => [
            static fn(self $test) => $test->stand(
                HookCallsFake::rendering(),
            ),
            Destination::Rendering,
            Destination::Rendering,
        ];
        yield 'in a block or a shortcode in an open call' => [
            static fn(self $test) => $test->standInOpenCall(
                HookCallsFake::rendering(),
            ),
            Destination::OpenCall,
            Destination::OpenCall,
        ];
        yield 'in code whose texts go elsewhere' => [
            static fn(self $test) => $test->standInOpenCall(
                HookCallsFake::rendering(),
                HookCallsFake::boundary(Destination::Elsewhere),
                HookCallsFake::rendering(),
            ),
            Destination::Elsewhere,
            Destination::Elsewhere,
        ];
        yield 'in a request that shows its texts itself' => [
            static fn(self $test) => $test->standInOpenCall(
                HookCallsFake::boundary(Destination::Page),
            ),
            Destination::Page,
            Destination::Page,
        ];
        yield 'in a block of such a request' => [
            static fn(self $test) => $test->standInOpenCall(
                HookCallsFake::boundary(Destination::Page),
                HookCallsFake::rendering(),
            ),
            Destination::Rendering,
            Destination::Rendering,
        ];
        // other code may put the callbacks away for a moment,
        // so that nothing tells whether the call ends
        yield 'in a call that lost its last callback' => [
            static function (self $test): void {
                $test->standInOpenCall();
                unset(
                    $test->callbacks['the_content']
                        ->functions[$test->ends['the_content']],
                );
            },
            Destination::Page,
            Destination::OpenCall,
        ];
        // other code may have added a callback of the first priority
        // before the first `FilterCallback`
        yield 'in a call before its first callback' => [
            static function (self $test): void {
                $test->callbacks['the_title']->isRunningFirstPriority = true;
                $test->stand($test->call('the_title'));
            },
            Destination::Page,
            Destination::OpenCall,
        ];
        yield 'in a call after its first priority that none opened' => [
            static fn(self $test) => $test->stand($test->call('the_title')),
            Destination::Page,
            Destination::Page,
        ];
        yield 'in a call of the first priority that nothing ends' => [
            static function (self $test): void {
                $callbacks = $test->callbacks['the_title'];
                $callbacks->isRunningFirstPriority = true;
                unset($callbacks->functions[$test->ends['the_title']]);
                $test->stand($test->call('the_title'));
            },
            Destination::Page,
            Destination::Page,
        ];
        // nothing tells whether its text goes into the call
        yield 'in a fiber that other code resumed in an open call' => [
            static fn(self $test) => $test->standInOpenCall(
                HookCallsFake::fiber(self::fiber(), true),
            ),
            Destination::Page,
            Destination::OpenCall,
        ];
        yield 'in a fiber that started in an open call' => [
            static fn(self $test) => $test->standInOpenCall(
                HookCallsFake::fiber(self::fiber(), false),
            ),
            Destination::OpenCall,
            Destination::OpenCall,
        ];
    }

    /**
     * @param \Closure(self): void $arrange
     */
    #[Test]
    #[DataProvider('states')]
    public function tellsWhereATextGoesThatIsRenderedAtTheMoment(
        \Closure $arrange,
        Destination $ofHtml,
        Destination $ofPlainText,
    ): void {
        $arrange($this);

        self::assertSame(
            [$ofHtml, $ofPlainText],
            [
                $this->openCalls->destination(TextKind::Html),
                $this->openCalls->destination(TextKind::PlainText),
            ],
        );
    }

    /**
     * the call does not go into itself
     */
    #[Test]
    public function sendsTheTextOfAnOutermostCallToThePage(): void
    {
        $this->standInOpenCall();

        self::assertSame(
            Destination::Page,
            $this->openCalls->destinationOf($this->starts['the_content']),
        );
    }

    #[Test]
    public function sendsThePlainTextOfAnOutermostCallToThePage(): void
    {
        $this->stand($this->call('document_title'));
        $this->openCalls->open($this->starts['document_title'], 1);

        self::assertSame(
            Destination::Page,
            $this->openCalls->destinationOf($this->ends['document_title']),
        );
    }

    /**
     * a callback that runs in a call of another filter
     * counts as run by hand,
     * also where no function of other code stands between the two
     */
    #[Test]
    public function takesTheTextOfACallbackInACallOfAnotherFilterIntoIt(): void
    {
        $this->stand($this->call('the_excerpt'));
        $this->openCalls->open($this->starts['the_excerpt'], 1);

        self::assertSame(
            Destination::OpenCall,
            $this->openCalls->destinationOf($this->starts['the_title']),
        );
    }

    #[Test]
    public function takesTheTextOfACallbackRunByHandIntoTheOpenCall(): void
    {
        $this->standInOpenCall(HookCallsFake::functionOfOtherCode());

        self::assertSame(
            Destination::OpenCall,
            $this->openCalls->destinationOf($this->starts['the_content']),
        );
    }

    /**
     * the filter of a block or a shortcode, what stands around its call,
     * and where its text goes
     *
     * @return iterable<string, array{
     *     string,
     *     list<\Closure(RunningCallsBuilder): void>,
     *     Destination,
     * }>
     */
    public static function renderings(): iterable
    {
        yield 'a block' => [
            'render_block',
            [HookCallsFake::rendering()],
            Destination::Page,
        ];
        yield 'a block of one name' => [
            'render_block_core/paragraph',
            [HookCallsFake::rendering()],
            Destination::Page,
        ];
        yield 'a block in a block' => [
            'render_block',
            [HookCallsFake::rendering(), HookCallsFake::rendering()],
            Destination::Rendering,
        ];
        yield 'a block before WordPress renders it' => [
            'pre_render_block',
            [],
            Destination::Page,
        ];
        yield 'a block in a block before WordPress renders it' => [
            'pre_render_block',
            [HookCallsFake::rendering()],
            Destination::Rendering,
        ];
        yield 'a shortcode' => [
            'do_shortcode_tag',
            [HookCallsFake::rendering()],
            Destination::Page,
        ];
        yield 'a shortcode in the tag of an element' => [
            'do_shortcode_tag',
            [
                HookCallsFake::searchInHtmlTags(),
                HookCallsFake::rendering(),
            ],
            Destination::HtmlTag,
        ];
        yield 'a shortcode in a shortcode in the tag of an element' => [
            'pre_do_shortcode_tag',
            [
                HookCallsFake::searchInHtmlTags(),
                HookCallsFake::rendering(),
                HookCallsFake::rendering(),
            ],
            Destination::Rendering,
        ];
        yield 'a block in code whose texts go elsewhere' => [
            'render_block',
            [
                HookCallsFake::boundary(Destination::Elsewhere),
                HookCallsFake::rendering(),
                HookCallsFake::rendering(),
            ],
            Destination::Elsewhere,
        ];
    }

    /**
     * WordPress applies the filter inside the rendering that it finishes,
     * but for `pre_render_block`
     *
     * @param list<\Closure(RunningCallsBuilder): void> $around
     */
    #[Test]
    #[DataProvider('renderings')]
    public function tellsWhereTheHtmlOfABlockOrAShortcodeGoes(
        string $filter,
        array $around,
        Destination $destination,
    ): void {
        $callback = self::filterCallback($filter, TextKind::Html);
        $this->stand(
            ...$around,
            ...[HookCallsFake::call(
                $filter,
                new HookCallbacksFake($callback),
            )],
        );

        self::assertSame(
            $destination,
            $this->openCalls->destinationOf($callback),
        );
    }

    /**
     * other code may add the callbacks of a filter anew under its own keys,
     * so that only their priorities tell what is left of them
     */
    #[Test]
    public function tellsTheEndOfACallWithoutItsKeysByTheLastPriority(): void
    {
        $callbacks = $this->callbacks['the_content'];
        unset(
            $callbacks->functions[$this->starts['the_content']],
            $callbacks->functions[$this->ends['the_content']],
        );
        $callbacks->hasLast = true;
        $this->stand($this->call('the_content'));
        $this->openCalls->open($this->starts['the_content'], 1);

        $open = $this->openCalls->destination(TextKind::Html);
        $callbacks->hasLast = false;

        self::assertSame(Destination::OpenCall, $open);
        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::Html),
        );
        self::assertNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    #[Test]
    public function setsNoTagsAsideInACallThatLostItsLastCallback(): void
    {
        $this->standInOpenCall();
        unset(
            $this->callbacks['the_content']
                ->functions[$this->ends['the_content']],
        );

        self::assertNull(
            $this->openCalls->current($this->starts['the_content']),
        );
    }

    /**
     * an error in a callback, once caught, leaves its call open
     */
    #[Test]
    public function countsNoCallThatAnErrorStopped(): void
    {
        $this->standInOpenCall($this->call('the_title'));
        $this->openCalls->open($this->starts['the_title'], 1);

        $this->stand();

        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::Html),
        );
        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::PlainText),
        );
    }

    /**
     * a stopped call stands at the depth of the next call
     * in its place, which may be one of another filter
     * that runs the same callbacks, where code has made one hook of two
     */
    #[Test]
    public function takesNoStoppedCallForACallOfAnotherFilter(): void
    {
        $this->standInOpenCall();

        $this->stand(
            HookCallsFake::call('the_title', $this->callbacks['the_content']),
        );

        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::PlainText),
        );
    }

    /**
     * other code may remove every callback of the filter after the error:
     * WordPress then holds those that are added later in another object,
     * and nothing would finish a text that kept its placeholders
     */
    #[Test]
    public function takesNoStoppedCallForACallOfOtherCallbacks(): void
    {
        $this->stand($this->call('document_title'));
        $this->openCalls->open($this->starts['document_title'], 1);

        $this->stand(
            HookCallsFake::call('document_title', new HookCallbacksFake()),
        );

        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::PlainText),
        );
    }

    /**
     * other code may go on with a fiber after an error stopped a call in it:
     * the text of the next call at that depth goes by what stands around it,
     * not by what stood around the stopped one
     */
    #[Test]
    public function opensACallInPlaceOfAStoppedOneAtItsDepth(): void
    {
        $fiber = self::fiber();
        $this->standInOpenCall(
            HookCallsFake::fiber($fiber, false),
            $this->call('the_title'),
        );
        $this->openCalls->open($this->starts['the_title'], 1);
        $this->stand(
            $this->call('the_content'),
            HookCallsFake::fiber($fiber, true),
            $this->call('the_title'),
        );

        $this->openCalls->open($this->starts['the_title'], 1);

        self::assertSame(
            Destination::Page,
            $this->openCalls
                ->current($this->starts['the_title'])?->destination,
        );
    }

    /**
     * a call may lack the first `FilterCallback`,
     * as where other code has removed it by its priority:
     * the last one then takes no stopped call for its own
     */
    #[Test]
    public function dropsTheStoppedCallsAtTheDepthOfACallAndDeeper(): void
    {
        $this->standInOpenCall($this->call('the_title'));
        $this->openCalls->open($this->starts['the_title'], 1);

        $this->stand($this->call('the_excerpt'));
        $this->openCalls->open($this->starts['the_excerpt'], 1);
        $this->stand($this->call('the_excerpt'), $this->call('the_title'));

        self::assertNull($this->openCalls->current($this->ends['the_title']));
    }

    #[Test]
    public function keepsTheCallsAroundACallThatOpens(): void
    {
        $this->standInOpenCall($this->call('the_title'));

        $this->openCalls->open($this->starts['the_title'], 1);
        $this->stand($this->call('the_content'));

        self::assertNotNull(
            $this->openCalls->current($this->ends['the_content']),
        );
    }

    /**
     * no code that the ending runs sees a value
     */
    #[Test]
    public function finishesTheTextOfTheCallBeforeItClosesIt(): void
    {
        $this->standInOpenCall();
        $given = null;

        $closed = $this->openCalls->close(
            $this->ends['the_content'],
            'text',
            function (
                string $text,
                Destination $destination,
                TagDisplay $tagDisplay,
            ) use (&$given): string {
                $given = [
                    $text,
                    $destination,
                    $tagDisplay,
                    $this->openCalls->destination(TextKind::Html),
                ];

                return 'finished';
            },
        );

        self::assertSame('finished', $closed);
        self::assertSame(
            [
                'text',
                Destination::Page,
                TagDisplay::Values,
                Destination::OpenCall,
            ],
            $given,
        );
        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::Html),
        );
    }

    /**
     * a callback of other code may return what is no text
     */
    #[Test]
    public function closesTheCallWhoseTextIsNoString(): void
    {
        $this->standInOpenCall();

        $closed = $this->close('the_content', null);

        self::assertNull($closed);
        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::Html),
        );
    }

    #[Test]
    public function closesTheCallWhoseEndingThrows(): void
    {
        $this->standInOpenCall();

        try {
            $this->openCalls->close(
                $this->ends['the_content'],
                'text',
                static fn(): never => throw new \RuntimeException('stopped.'),
            );
            self::fail('the exception of the ending was not thrown.');
        } catch (\RuntimeException) {
        }

        self::assertSame(
            Destination::Page,
            $this->openCalls->destination(TextKind::Html),
        );
    }

    /**
     * the filter `zminna_keeps_tags` is asked once for a text,
     * so that the text is finished as its tags were set aside
     */
    #[Test]
    public function finishesTheTextWithTheTagDisplayOfTheStartOfItsCall(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $this->standInOpenCall();
        $this->hooks->keepsTags = false;

        $closed = $this->close('the_content', 'text');

        self::assertSame('TEXT Page Tags', $closed);
        self::assertSame([true], $this->hooks->keepsTagsArguments);
    }

    /**
     * the call around may lose its last callback meanwhile,
     * so that the text goes to the page
     */
    #[Test]
    public function asksTheTagDisplayAgainWhereTheTextGoesElsewhere(): void
    {
        $this->servedRequest->isForTheAdmin = true;
        $this->standInOpenCall($this->call('the_title'));
        $this->openCalls->open($this->starts['the_title'], 1);
        $undecided = $this->openCalls
            ->current($this->starts['the_title'])?->tagDisplay;
        unset(
            $this->callbacks['the_content']
                ->functions[$this->ends['the_content']],
        );

        $closed = $this->close('the_title', 'text');

        self::assertSame(TagDisplay::Undecided, $undecided);
        self::assertSame('TEXT Page Tags', $closed);
        self::assertSame(
            [true, false, true],
            $this->hooks->keepsTagsArguments,
        );
    }

    /**
     * a call in a fiber may have the depth of one outside it
     */
    #[Test]
    public function keepsTheOpenCallsOfEachCallStackApart(): void
    {
        $fiber = self::fiber();
        $this->standInOpenCall(
            HookCallsFake::fiber($fiber, false),
            $this->call('the_title'),
        );
        $this->openCalls->open($this->starts['the_title'], 2);

        $title = $this->openCalls->current($this->starts['the_title']);
        $this->stand($this->call('the_content'));
        $content = $this->openCalls->current($this->starts['the_content']);
        $this->stand(
            HookCallsFake::call('wp_footer'),
            HookCallsFake::fiber($fiber, true),
            $this->call('the_title'),
        );

        self::assertSame(2, $title?->siteId);
        self::assertSame(1, $content?->siteId);
        self::assertSame(
            $title,
            $this->openCalls->current($this->starts['the_title']),
        );
    }

    /**
     * what goes on with the fiber of a call, and where the HTML
     * of the call goes that opened in an open call of `the_content`
     *
     * @return iterable<string, array{
     *     \Closure(self): list<\Closure(RunningCallsBuilder): void>,
     *     Destination,
     * }>
     */
    public static function resumptions(): iterable
    {
        yield 'code in the call that was open at its start' => [
            static fn(self $test): array => [$test->call('the_content')],
            Destination::OpenCall,
        ];
        yield 'code after that call' => [
            static fn(self $test): array => [
                HookCallsFake::call('wp_footer'),
            ],
            Destination::Page,
        ];
        yield 'code in another open call' => [
            static function (self $test): array {
                $test->stand($test->call('the_excerpt'));
                $test->openCalls->open($test->starts['the_excerpt'], 1);

                return [$test->call('the_excerpt')];
            },
            Destination::Page,
        ];
    }

    /**
     * the HTML of a call goes into the calls that were open when it opened,
     * as long as they run,
     * and into no other one in which code goes on with its fiber
     *
     * @param \Closure(self): list<\Closure(RunningCallsBuilder): void> $resume
     */
    #[Test]
    #[DataProvider('resumptions')]
    public function takesTheHtmlOfACallIntoTheCallsOpenAtItsStart(
        \Closure $resume,
        Destination $destination,
    ): void {
        $fiber = self::fiber();
        $this->standInOpenCall(
            HookCallsFake::fiber($fiber, false),
            $this->call('the_title'),
        );
        $this->openCalls->open($this->starts['the_title'], 1);

        $this->stand(
            ...$resume($this),
            ...[
                HookCallsFake::fiber($fiber, true),
                $this->call('the_title'),
            ],
        );

        self::assertSame(
            $destination,
            $this->openCalls->destinationOf($this->ends['the_title']),
        );
    }

    /**
     * sets what stands on the call stack, the outermost first
     *
     * @param \Closure(RunningCallsBuilder): void ...$stack
     */
    private function stand(\Closure ...$stack): void
    {
        $this->hookCalls->stack = array_values($stack);
    }

    /**
     * opens a call of `the_content` on the first site
     * and sets what stands in it
     *
     * @param \Closure(RunningCallsBuilder): void ...$inside
     */
    private function standInOpenCall(\Closure ...$inside): void
    {
        $this->stand($this->call('the_content'));
        $this->openCalls->open($this->starts['the_content'], 1);
        $this->stand($this->call('the_content'), ...$inside);
    }

    /**
     * a call of the filter with its callbacks
     *
     * @return \Closure(RunningCallsBuilder): void
     */
    private function call(string $filter): \Closure
    {
        return HookCallsFake::call($filter, $this->callbacks[$filter]);
    }

    /**
     * puts a function of other code in place of the first callback,
     * another one at each call: since PHP 8.6 a static closure
     * that captures nothing is one object, however often its expression runs
     */
    private function wrap(string $filter): void
    {
        $this->callbacks[$filter]->functions[$this->starts[$filter]]
            = new class {
                public function __invoke(mixed $text): mixed
                {
                    return $text;
                }
            };
    }

    /**
     * closes the call from the last callback of the filter with an ending
     * that tells what it was given; a text that it never got stays as it is
     */
    private function close(string $filter, mixed $text): mixed
    {
        return $this->openCalls->close(
            $this->ends[$filter],
            $text,
            self::ending(...),
        );
    }

    /**
     * the text in capitals, with the destination and the display of the tags
     * after it where they are not a page and values
     */
    private static function ending(
        string $open,
        Destination $destination,
        TagDisplay $tagDisplay,
    ): string {
        $text = strtoupper($open);

        if (
            $destination === Destination::Page
            && $tagDisplay === TagDisplay::Values
        ) {
            return $text;
        }

        return "{$text} {$destination->name} {$tagDisplay->name}";
    }

    private static function filterCallback(
        string $filter,
        TextKind $textKind,
    ): FilterCallback {
        return new FilterCallback(
            $filter,
            $textKind,
            static fn(FilterCallback $callback, mixed $text): mixed => $text,
        );
    }

    /**
     * @return \Fiber<mixed, mixed, mixed, mixed>
     */
    private static function fiber(): \Fiber
    {
        return new \Fiber(static fn(): null => null);
    }
}
