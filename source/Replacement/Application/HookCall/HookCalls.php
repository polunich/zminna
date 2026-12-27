<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Domain\HookCall\RunningCalls;

/**
 * tells the calls of filters and actions that are in progress,
 * and the callbacks of a hook, by the object that holds them
 * (`RunningCall::$callbacks`)
 *
 * @internal
 */
interface HookCalls
{
    /**
     * the calls in progress, without a call that an error stopped
     */
    public function running(): RunningCalls;

    /**
     * what WordPress runs in place of the callback: the callback itself,
     * a function that other code has put there, as one that measures its time,
     * or null where the callback is gone
     */
    public function functionOf(
        ?object $callbacks,
        FilterCallback $callback,
    ): mixed;

    /**
     * whether WordPress runs the callbacks of the first priority,
     * as far as it tells: of calls of a hook one inside another
     * it tells the priority of the outermost
     */
    public function isRunningFirstPriority(?object $callbacks): bool;

    /**
     * whether there is a callback of the last priority
     */
    public function hasLastCallback(?object $callbacks): bool;
}
