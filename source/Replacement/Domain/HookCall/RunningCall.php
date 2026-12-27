<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\HookCall;

/**
 * a call of a filter or an action that is in progress
 *
 * @internal
 */
final readonly class RunningCall
{
    /**
     * @param string|null $hookName the name of the filter or the action,
     *        or null where code runs the callbacks of a hook without its name
     * @param int $depth the number of the calls of its call stack,
     *        this one and those around it, the same at both ends of the call
     * @param \Fiber<mixed, mixed, mixed, mixed>|null $fiber
     *        the fiber whose call stack the call stands on,
     *        or null outside every fiber
     * @param object|null $callbacks the object that holds the callbacks
     *        of the hook: WordPress drops it when other code removes them all,
     *        and makes another one for those that code adds later
     */
    public function __construct(
        public ?string $hookName,
        public int $depth,
        public ?\Fiber $fiber,
        public ?object $callbacks = null,
    ) {}

    /**
     * whether the call is one of the filter,
     * as a call without a name may be
     */
    public function isOf(string $filterName): bool
    {
        return ($this->hookName ?? $filterName) === $filterName;
    }
}
