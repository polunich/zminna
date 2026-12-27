<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\HookCall;

/**
 * builds the calls in progress from what stands on the call stack,
 * which it is told one after another,
 * from the callback that asks for the calls outwards.
 *
 * nothing tells whether a text rendered in a destructor
 * or in a fiber that other code resumed
 * becomes a part of the text that is rendered around it.
 * HTML is taken for no part of it, as its escaped values do no harm there;
 * a plain text is taken for one, so that it keeps its placeholders
 *
 * @internal
 */
final class RunningCallsBuilder
{
    /** @var list<RunningCall> */
    private array $calls = [];

    /**
     * the calls of the call stack at hand, whose depths its end tells,
     * each with its hook and the object of its callbacks
     *
     * @var list<array{string|null, object|null}>
     */
    private array $callsOfStack = [];

    private int $distance = 0;

    private int $renderingCount = 0;

    private bool $isInHtmlTag = false;

    /**
     * what takes a text for certain: what stands before the first fiber
     * that other code resumed or the first destructor, once there is one
     */
    private ?Nesting $certainNesting = null;

    /** the nesting of a text of HTML, once a boundary ends it */
    private ?Nesting $ofHtml = null;

    /**
     * the nesting of a plain text,
     * once a boundary ends it that comes before what sets `$certainNesting`
     */
    private ?Nesting $ofPlainText = null;

    /**
     * a call of a filter or an action, as `RunningCall` describes it
     */
    public function addCall(?string $hookName, ?object $callbacks): void
    {
        $this->callsOfStack[] = [$hookName, $callbacks];
    }

    /**
     * a function from outside the plugin
     */
    public function addFunctionOfOtherCode(): void
    {
        if ($this->callCount() === 0) {
            $this->distance++;
        }
    }

    /**
     * code whose texts go to the destination, whatever stands around it
     */
    public function addBoundary(Destination $destination): void
    {
        if ($this->certainNesting !== null) {
            $this->ofHtml ??= $this->certainNesting
                ->withOutermost($destination);

            return;
        }

        $nesting = $this->nesting($destination);
        $this->ofHtml ??= $nesting;
        $this->ofPlainText ??= $nesting;
    }

    /**
     * the rendering of a block or a shortcode
     */
    public function addRendering(): void
    {
        $this->renderingCount++;
    }

    /**
     * the search for shortcodes in the tags of elements
     */
    public function addSearchInHtmlTags(): void
    {
        if ($this->renderingCount === 1) {
            $this->isInHtmlTag = true;
        }
    }

    /**
     * a destructor, which runs where the last reference to its object goes
     */
    public function addDestructor(): void
    {
        $this->certainNesting ??= $this->nesting(Destination::Page);
    }

    /**
     * the start of a fiber or what resumed it,
     * where the call stack of the fiber ends
     *
     * @param \Fiber<mixed, mixed, mixed, mixed> $fiber
     */
    public function addFiber(\Fiber $fiber, bool $isResumed): void
    {
        $this->endCallStack($fiber);

        if ($isResumed) {
            $this->certainNesting ??= $this->nesting(Destination::Page);
        }
    }

    public function build(): RunningCalls
    {
        $this->endCallStack(null);
        $nesting = $this->nesting(Destination::Page);

        return new RunningCalls(
            $this->calls,
            $this->calls === [] ? 0 : $this->distance,
            $this->ofHtml ?? $this->certainNesting ?? $nesting,
            $this->ofPlainText ?? $nesting,
        );
    }

    /**
     * @param \Fiber<mixed, mixed, mixed, mixed>|null $fiber
     */
    private function endCallStack(?\Fiber $fiber): void
    {
        $depth = count($this->callsOfStack);

        foreach ($this->callsOfStack as [$hookName, $callbacks]) {
            $this->calls[] = new RunningCall(
                $hookName,
                $depth--,
                $fiber,
                $callbacks,
            );
        }

        $this->callsOfStack = [];
    }

    private function callCount(): int
    {
        return count($this->calls) + count($this->callsOfStack);
    }

    /**
     * what a text goes into, of what the builder was told so far
     */
    private function nesting(Destination $outermost): Nesting
    {
        return new Nesting(
            $this->callCount(),
            $this->renderingCount,
            $this->isInHtmlTag,
            $outermost,
        );
    }
}
