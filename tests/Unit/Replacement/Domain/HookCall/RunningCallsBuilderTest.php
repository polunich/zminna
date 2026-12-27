<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\HookCall;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\HookCall\Nesting;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCall;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCallsBuilder;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * each test tells the builder what stands on a call stack,
 * from the code that asks outwards
 */
final class RunningCallsBuilderTest extends TestCase
{
    private RunningCallsBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new RunningCallsBuilder();
    }

    #[Test]
    public function givesNoCallOutsideEveryCall(): void
    {
        $this->builder->addFunctionOfOtherCode();

        $calls = $this->builder->build();

        self::assertSame([], $calls->calls);
        self::assertNull($calls->innermost());
        self::assertSame(0, $calls->distance);
        self::assertEquals(
            new Nesting(0, 0, false, Destination::Page),
            $calls->nesting(TextKind::Html),
        );
        self::assertEquals(
            new Nesting(0, 0, false, Destination::Page),
            $calls->nesting(TextKind::PlainText),
        );
    }

    #[Test]
    public function givesTheCallsTheInnermostFirstWithTheirDepths(): void
    {
        $callbacks = new \stdClass();
        $this->builder->addCall('the_title', $callbacks);
        $this->builder->addCall(null, null);
        $this->builder->addCall('the_content', null);

        $calls = $this->builder->build();

        self::assertEquals(
            [
                new RunningCall('the_title', 3, null, $callbacks),
                new RunningCall(null, 2, null),
                new RunningCall('the_content', 1, null),
            ],
            $calls->calls,
        );
        self::assertSame($callbacks, $calls->innermost()?->callbacks);
        self::assertSame($calls->calls, $calls->enclosing(TextKind::Html));
        self::assertSame($calls->calls, $calls->enclosing(TextKind::PlainText));
    }

    /**
     * only those between the code that asks and the innermost call
     * tell whether the call runs that code itself
     */
    #[Test]
    public function countsTheFunctionsOfOtherCodeInsideTheInnermostCall(): void
    {
        $this->builder->addFunctionOfOtherCode();
        $this->builder->addFunctionOfOtherCode();
        $this->builder->addCall('the_title', null);
        $this->builder->addFunctionOfOtherCode();
        $this->builder->addCall('the_content', null);

        self::assertSame(2, $this->builder->build()->distance);
    }

    /**
     * a call keeps its depth wherever other code goes on with its fiber
     */
    #[Test]
    public function countsTheDepthsOfEachCallStackApart(): void
    {
        $fiber = self::fiber();
        $this->builder->addCall('the_title', null);
        $this->builder->addFiber($fiber, false);
        $this->builder->addCall('the_excerpt', null);
        $this->builder->addCall('the_content', null);

        self::assertEquals(
            [
                new RunningCall('the_title', 1, $fiber),
                new RunningCall('the_excerpt', 2, null),
                new RunningCall('the_content', 1, null),
            ],
            $this->builder->build()->calls,
        );
    }

    #[Test]
    public function endsWhatATextGoesIntoAtABoundary(): void
    {
        $this->builder->addCall('the_title', null);
        $this->builder->addRendering();
        $this->builder->addBoundary(Destination::Elsewhere);
        $this->builder->addRendering();
        $this->builder->addCall('the_content', null);

        $calls = $this->builder->build();

        foreach (TextKind::cases() as $textKind) {
            self::assertEquals(
                new Nesting(1, 1, false, Destination::Elsewhere),
                $calls->nesting($textKind),
            );
            self::assertSame(
                ['the_title'],
                array_column($calls->enclosing($textKind), 'hookName'),
            );
        }

        self::assertCount(2, $calls->calls);
    }

    #[Test]
    public function endsWhatATextGoesIntoAtTheFirstBoundary(): void
    {
        $this->builder->addBoundary(Destination::Page);
        $this->builder->addCall('the_title', null);
        $this->builder->addBoundary(Destination::Elsewhere);

        self::assertEquals(
            new Nesting(0, 0, false, Destination::Page),
            $this->builder->build()->nesting(TextKind::Html),
        );
    }

    #[Test]
    public function countsTheRenderingsAroundTheCode(): void
    {
        $this->builder->addRendering();
        $this->builder->addCall('the_content', null);
        $this->builder->addRendering();

        self::assertEquals(
            new Nesting(1, 2, false, Destination::Page),
            $this->builder->build()->nesting(TextKind::Html),
        );
    }

    #[Test]
    public function tellsAShortcodeInTheTagOfAnElement(): void
    {
        $this->builder->addRendering();
        $this->builder->addSearchInHtmlTags();
        $this->builder->addRendering();

        self::assertEquals(
            new Nesting(0, 2, true, Destination::Page),
            $this->builder->build()->nesting(TextKind::Html),
        );
    }

    /**
     * the text of a shortcode inside the one in the tag
     * goes into that shortcode
     */
    #[Test]
    public function tellsNoRenderingInsideAShortcodeInTheTagOfAnElement(): void
    {
        $this->builder->addRendering();
        $this->builder->addRendering();
        $this->builder->addSearchInHtmlTags();

        self::assertFalse(
            $this->builder->build()->nesting(TextKind::Html)->isInHtmlTag,
        );
    }

    /**
     * a callback that WordPress runs while it searches the tags
     * renders no shortcode
     */
    #[Test]
    public function tellsNoCodeInTheTagOfAnElementWithoutAShortcode(): void
    {
        $this->builder->addSearchInHtmlTags();
        $this->builder->addRendering();

        self::assertFalse(
            $this->builder->build()->nesting(TextKind::Html)->isInHtmlTag,
        );
    }

    /**
     * @return iterable<string, array{\Closure(RunningCallsBuilder): void}>
     */
    public static function uncertainCode(): iterable
    {
        yield 'a fiber that other code resumed' => [
            static fn(RunningCallsBuilder $builder)
                => $builder->addFiber(self::fiber(), true),
        ];
        yield 'a destructor' => [
            static fn(RunningCallsBuilder $builder)
                => $builder->addDestructor(),
        ];
    }

    /**
     * @param \Closure(RunningCallsBuilder): void $addUncertainCode
     */
    #[Test]
    #[DataProvider('uncertainCode')]
    public function takesNoHtmlIntoWhatStandsBehindUncertainCode(
        \Closure $addUncertainCode,
    ): void {
        $this->builder->addCall('the_title', null);
        $this->builder->addRendering();
        $addUncertainCode($this->builder);
        $this->builder->addRendering();
        $this->builder->addCall('the_content', null);

        $calls = $this->builder->build();

        self::assertEquals(
            new Nesting(1, 1, false, Destination::Page),
            $calls->nesting(TextKind::Html),
        );
        self::assertEquals(
            new Nesting(2, 2, false, Destination::Page),
            $calls->nesting(TextKind::PlainText),
        );
        self::assertSame(
            [['the_title'], ['the_title', 'the_content']],
            [
                array_column($calls->enclosing(TextKind::Html), 'hookName'),
                array_column(
                    $calls->enclosing(TextKind::PlainText),
                    'hookName',
                ),
            ],
        );
    }

    #[Test]
    public function takesNoHtmlBehindTheFirstUncertainCode(): void
    {
        $this->builder->addCall('the_title', null);
        $this->builder->addDestructor();
        $this->builder->addCall('the_excerpt', null);
        $this->builder->addFiber(self::fiber(), true);
        $this->builder->addCall('the_content', null);
        $this->builder->addDestructor();

        self::assertEquals(
            new Nesting(1, 0, false, Destination::Page),
            $this->builder->build()->nesting(TextKind::Html),
        );
    }

    /**
     * the code that starts a fiber runs its first part itself
     */
    #[Test]
    public function takesATextOfAFiberIntoTheCodeThatStartedIt(): void
    {
        $this->builder->addCall('the_title', null);
        $this->builder->addFiber(self::fiber(), false);
        $this->builder->addCall('the_content', null);

        self::assertEquals(
            new Nesting(2, 0, false, Destination::Page),
            $this->builder->build()->nesting(TextKind::Html),
        );
    }

    /**
     * @param \Closure(RunningCallsBuilder): void $addUncertainCode
     */
    #[Test]
    #[DataProvider('uncertainCode')]
    public function keepsABoundaryBehindUncertainCodeForHtmlAlone(
        \Closure $addUncertainCode,
    ): void {
        $this->builder->addCall('the_title', null);
        $addUncertainCode($this->builder);
        $this->builder->addCall('the_excerpt', null);
        $this->builder->addBoundary(Destination::Elsewhere);
        $this->builder->addCall('the_content', null);

        $calls = $this->builder->build();

        self::assertEquals(
            new Nesting(1, 0, false, Destination::Elsewhere),
            $calls->nesting(TextKind::Html),
        );
        self::assertEquals(
            new Nesting(3, 0, false, Destination::Page),
            $calls->nesting(TextKind::PlainText),
        );
    }

    /**
     * @param \Closure(RunningCallsBuilder): void $addUncertainCode
     */
    #[Test]
    #[DataProvider('uncertainCode')]
    public function keepsABoundaryInsideUncertainCode(
        \Closure $addUncertainCode,
    ): void {
        $this->builder->addBoundary(Destination::Elsewhere);
        $addUncertainCode($this->builder);
        $this->builder->addCall('the_content', null);

        $calls = $this->builder->build();

        foreach (TextKind::cases() as $textKind) {
            self::assertEquals(
                new Nesting(0, 0, false, Destination::Elsewhere),
                $calls->nesting($textKind),
            );
        }
    }

    /**
     * @return \Fiber<mixed, mixed, mixed, mixed>
     */
    private static function fiber(): \Fiber
    {
        return new \Fiber(static fn(): null => null);
    }
}
