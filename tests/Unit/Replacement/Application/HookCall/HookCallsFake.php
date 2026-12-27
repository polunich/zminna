<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\HookCall\HookCalls;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCalls;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCallsBuilder;

/**
 * the calls of a call stack that a test describes,
 * with the callbacks of `HookCallbacksFake`
 */
final class HookCallsFake implements HookCalls
{
    /**
     * what stands on the call stack, the outermost first, up to the code
     * that asks: each entry tells the builder of the calls its part
     *
     * @var list<\Closure(RunningCallsBuilder): void>
     */
    public array $stack = [];

    /**
     * a call of a hook, or one without a name
     *
     * @return \Closure(RunningCallsBuilder): void
     */
    public static function call(
        ?string $hookName,
        ?HookCallbacksFake $callbacks = null,
    ): \Closure {
        return static fn(RunningCallsBuilder $builder)
            => $builder->addCall($hookName, $callbacks);
    }

    /**
     * @return \Closure(RunningCallsBuilder): void
     */
    public static function functionOfOtherCode(): \Closure
    {
        return static fn(RunningCallsBuilder $builder)
            => $builder->addFunctionOfOtherCode();
    }

    /**
     * @return \Closure(RunningCallsBuilder): void
     */
    public static function boundary(Destination $destination): \Closure
    {
        return static fn(RunningCallsBuilder $builder)
            => $builder->addBoundary($destination);
    }

    /**
     * the rendering of a block or a shortcode
     *
     * @return \Closure(RunningCallsBuilder): void
     */
    public static function rendering(): \Closure
    {
        return static fn(RunningCallsBuilder $builder)
            => $builder->addRendering();
    }

    /**
     * @return \Closure(RunningCallsBuilder): void
     */
    public static function searchInHtmlTags(): \Closure
    {
        return static fn(RunningCallsBuilder $builder)
            => $builder->addSearchInHtmlTags();
    }

    /**
     * the code that started the fiber or resumed it:
     * what follows stands on the call stack of the fiber
     *
     * @param \Fiber<mixed, mixed, mixed, mixed> $fiber
     *
     * @return \Closure(RunningCallsBuilder): void
     */
    public static function fiber(\Fiber $fiber, bool $isResumed): \Closure
    {
        return static fn(RunningCallsBuilder $builder)
            => $builder->addFiber($fiber, $isResumed);
    }

    public function running(): RunningCalls
    {
        $builder = new RunningCallsBuilder();

        foreach (array_reverse($this->stack) as $entry) {
            $entry($builder);
        }

        return $builder->build();
    }

    public function functionOf(
        ?object $callbacks,
        FilterCallback $callback,
    ): mixed {
        return $callbacks instanceof HookCallbacksFake
            ? $callbacks->functions[$callback] ?? null
            : null;
    }

    public function isRunningFirstPriority(?object $callbacks): bool
    {
        return $callbacks instanceof HookCallbacksFake
            && $callbacks->isRunningFirstPriority;
    }

    public function hasLastCallback(?object $callbacks): bool
    {
        return $callbacks instanceof HookCallbacksFake && $callbacks->hasLast;
    }
}
