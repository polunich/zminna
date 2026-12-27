<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Application\TagDisplay\Policy;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\HookCall\RenderingFilters;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCall;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCalls;
use Polunich\Zminna\Replacement\Domain\TagDisplay;
use Polunich\Zminna\Replacement\Domain\TextKind;

/**
 * the calls of filters that are in progress and finish their texts:
 * those whose first `FilterCallback` has run and whose last has not
 *
 * @internal
 */
final class OpenCalls
{
    /**
     * by the call stack that the calls stand on, a fiber,
     * or this object for the one outside every fiber,
     * then by the depth of the call.
     * a call that an error stopped stays here until another one opens
     * at its depth or at a lesser one: it counts for nothing,
     * as no such call is in progress
     *
     * @var \WeakMap<object, array<int, OpenCall>>
     */
    private \WeakMap $openCalls;

    /**
     * the callback that ends the calls of each filter
     *
     * @var array<string, FilterCallback>
     */
    private array $ends = [];

    /**
     * by each callback in place of which WordPress runs another function,
     * that function and the least count of functions of other code
     * that stood between a call and the callback
     *
     * @var \WeakMap<FilterCallback, array{mixed, int}>
     */
    private \WeakMap $replacedCallbacks;

    public function __construct(
        private readonly HookCalls $hookCalls,
        private readonly Policy $tagDisplayPolicy,
    ) {
        $this->openCalls = new \WeakMap();
        $this->replacedCallbacks = new \WeakMap();
    }

    /**
     * names the last callback of a filter, which ends each of its calls
     */
    public function endBy(FilterCallback $end): void
    {
        $this->ends[$end->hookName] = $end;
    }

    /**
     * opens the call that runs the callback, the first of its filter,
     * unless code runs it by hand, as nothing would close the call
     */
    public function open(FilterCallback $callback, int $siteId): void
    {
        $calls = $this->hookCalls->running();
        $call = $this->callOf($callback, $calls);

        if ($call === null) {
            return;
        }

        $stack = $call->fiber ?? $this;
        // the call is the innermost one, so that an error has stopped
        // every other one of its depth and every deeper one
        $openCalls = array_filter(
            $this->openCalls[$stack] ?? [],
            static fn(int $depth): bool => $depth < $call->depth,
            ARRAY_FILTER_USE_KEY,
        );
        $this->openCalls[$stack] = $openCalls;
        $destination = $this->destinationIn(
            $calls,
            $callback->textKind,
            $callback->hookName,
            $call,
        );
        $openCalls[$call->depth] = new OpenCall(
            $callback->hookName,
            $call->callbacks,
            $this->hookCalls
                ->functionOf($call->callbacks, $callback) !== null,
            $siteId,
            $destination,
            $this->tagDisplayPolicy->tagDisplay($destination),
            $this->enclosingCalls($calls, $callback->textKind),
        );
        $this->openCalls[$stack] = $openCalls;
    }

    /**
     * the open call that runs the callback,
     * or null where there is none or its last callback is gone:
     * nothing would finish its text
     */
    public function current(FilterCallback $callback): ?OpenCall
    {
        $call = $this->callOf($callback, $this->hookCalls->running());
        $openCall = $call === null ? null : $this->openCall($call);

        return $openCall !== null && $this->hasEnd($openCall)
            ? $openCall
            : null;
    }

    /**
     * closes the call that runs the callback, the last of its filter,
     * with its text, which the ending finishes for where it goes.
     * the call is open until then,
     * so that no code that the ending runs sees a value
     *
     * @param \Closure(string, Destination, TagDisplay): string $ending
     */
    public function close(
        FilterCallback $callback,
        mixed $text,
        \Closure $ending,
    ): mixed {
        $calls = $this->hookCalls->running();
        $call = $this->callOf($callback, $calls);
        $openCall = $call === null ? null : $this->openCall($call);

        if ($call === null || $openCall === null) {
            return $text;
        }

        try {
            if (!is_string($text)) {
                return $text;
            }

            $destination = $this->destinationIn(
                $calls,
                $callback->textKind,
                $callback->hookName,
                $call,
            );

            // the destination is another one than at the start of the call
            // where, meanwhile, a call around it has ended or lost its end
            return $ending(
                $text,
                $destination,
                $destination === $openCall->destination
                    ? $openCall->tagDisplay
                    : $this->tagDisplayPolicy->tagDisplay($destination),
            );
        } finally {
            $openCalls = $this->openCalls[$call->fiber ?? $this];
            unset($openCalls[$call->depth]);
            $this->openCalls[$call->fiber ?? $this] = $openCalls;
        }
    }

    /**
     * where a text of the kind goes that is rendered at this moment
     */
    public function destination(TextKind $textKind): Destination
    {
        return $this->destinationIn($this->hookCalls->running(), $textKind);
    }

    /**
     * where the text of the call goes that runs the callback
     */
    public function destinationOf(FilterCallback $callback): Destination
    {
        $calls = $this->hookCalls->running();

        return $this->destinationIn(
            $calls,
            $callback->textKind,
            $callback->hookName,
            $this->callOf($callback, $calls),
        );
    }

    /**
     * @param string|null $hookName the filter that gives the text, if any
     * @param RunningCall|null $givingCall the call of it that gives the text,
     *        or null where code runs a callback of the filter by hand
     */
    private function destinationIn(
        RunningCalls $calls,
        TextKind $textKind,
        ?string $hookName = null,
        ?RunningCall $givingCall = null,
    ): Destination {
        if ($this->isInOpenCall($calls, $textKind, $givingCall)) {
            return Destination::OpenCall;
        }

        $nesting = $calls->nesting($textKind);
        $filterRenderingCount = $hookName === null
            ? 0
            : RenderingFilters::renderingCount($hookName);

        return match (true) {
            $nesting->outermost === Destination::Elsewhere
                => Destination::Elsewhere,
            $nesting->renderingCount > $filterRenderingCount
                => Destination::Rendering,
            $nesting->isInHtmlTag => Destination::HtmlTag,
            default => $nesting->outermost,
        };
    }

    /**
     * whether a text of the kind becomes a part of the text of an open call.
     * a call that lost its end may get it back,
     * where other code has put the callbacks away for a moment,
     * so that nothing tells whether it ends: HTML takes its values,
     * which are escaped, and a plain text keeps its placeholders
     *
     * @param RunningCall|null $givingCall the call that gives the text, if any
     */
    private function isInOpenCall(
        RunningCalls $calls,
        TextKind $textKind,
        ?RunningCall $givingCall,
    ): bool {
        if ($textKind === TextKind::Html) {
            return array_filter(
                $this->enclosingCallsOfHtml($calls, $givingCall),
                $this->hasEnd(...),
            ) !== [];
        }

        foreach ($calls->enclosing($textKind) as $call) {
            if ($call !== $givingCall && (
                $this->openCall($call) !== null || $this->isBeforeStart($call)
            )) {
                return true;
            }
        }

        return false;
    }

    /**
     * the open calls whose text an HTML text becomes a part of.
     * that of a call goes into those that were open when it opened,
     * also where other code has resumed the fiber that it stands on
     *
     * @param RunningCall|null $givingCall the call that gives the text, if any
     *
     * @return array<OpenCall>
     */
    private function enclosingCallsOfHtml(
        RunningCalls $calls,
        ?RunningCall $givingCall,
    ): array {
        $openCall = $givingCall === null ? null : $this->openCall($givingCall);

        if ($openCall === null) {
            return $this->enclosingCalls($calls, TextKind::Html);
        }

        $running = array_map($this->openCall(...), $calls->calls);

        return array_filter(
            $openCall->enclosingCalls,
            static fn(OpenCall $enclosingCall): bool
                => in_array($enclosingCall, $running, true),
        );
    }

    /**
     * the open calls whose text a text of the kind may become a part of
     *
     * @return list<OpenCall>
     */
    private function enclosingCalls(
        RunningCalls $calls,
        TextKind $textKind,
    ): array {
        $openCalls = [];

        foreach ($calls->enclosing($textKind) as $call) {
            $openCall = $this->openCall($call);

            if ($openCall !== null) {
                $openCalls[] = $openCall;
            }
        }

        return $openCalls;
    }

    /**
     * the call that runs the callback, or null where code runs it by hand:
     * the innermost call is of another filter, or there is none,
     * or the callback stands further from it than where WordPress runs it
     */
    private function callOf(
        FilterCallback $callback,
        RunningCalls $calls,
    ): ?RunningCall {
        $call = $calls->innermost();

        if ($call === null || !$call->isOf($callback->hookName)) {
            return null;
        }

        $distance = $this->distance($callback, $call, $calls->distance);

        return $calls->distance <= $distance ? $call : null;
    }

    /**
     * how many functions of other code stand between the call
     * and the callback where WordPress runs it:
     * none, or, where WordPress runs another function in its place,
     * the fewest that were met so far
     */
    private function distance(
        FilterCallback $callback,
        RunningCall $call,
        int $foundDistance,
    ): int {
        $function = $this->hookCalls
            ->functionOf($call->callbacks, $callback);

        if ($function === $callback) {
            return 0;
        }

        [$knownFunction, $knownDistance]
            = $this->replacedCallbacks[$callback] ?? [null, $foundDistance];
        $distance = $function === $knownFunction
            ? min($knownDistance, $foundDistance)
            : $foundDistance;
        $this->replacedCallbacks[$callback] = [$function, $distance];

        return $distance;
    }

    /**
     * the call as an open one, or null where it opened none.
     * what is kept at its depth may be a stopped call:
     * one of another filter, or one of the same filter
     * whose callbacks other code has removed since,
     * so that the call runs those of another object.
     * the object alone does not tell filters apart,
     * as code may have made one hook of two
     */
    private function openCall(RunningCall $call): ?OpenCall
    {
        $openCall = $this->openCalls[$call->fiber ?? $this][$call->depth]
            ?? null;

        if (
            $openCall === null
            || !$call->isOf($openCall->hookName)
            || $call->callbacks !== $openCall->callbacks
        ) {
            return null;
        }

        return $openCall;
    }

    /**
     * whether the call has yet to run the callback that opens it:
     * other code may have added a callback of the first priority earlier
     */
    private function isBeforeStart(RunningCall $call): bool
    {
        $end = $this->ends[$call->hookName ?? ''] ?? null;

        return $end !== null
            && $this->hookCalls->isRunningFirstPriority($call->callbacks)
            && $this->hookCalls->functionOf($call->callbacks, $end) !== null;
    }

    /**
     * whether the call still has the callback that ends it
     */
    private function hasEnd(OpenCall $openCall): bool
    {
        if (!$openCall->isStartKnown) {
            return $this->hookCalls->hasLastCallback($openCall->callbacks);
        }

        $end = $this->ends[$openCall->hookName] ?? null;

        return $end !== null
            && $this->hookCalls
                ->functionOf($openCall->callbacks, $end) !== null;
    }
}
