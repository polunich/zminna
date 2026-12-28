<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * the callbacks of the hooks of WordPress,
 * for code that learns of an event through a hook of another plugin
 *
 * @internal
 */
interface HookCallbacks
{
    /**
     * has the callback run as the action or the filter fires
     *
     * @param int $priority callbacks of a lower one run first
     * @param int $argumentCount how many of the arguments of the hook
     *        the callback gets
     */
    public function add(
        string $hookName,
        \Closure $callback,
        int $priority = 10,
        int $argumentCount = 1,
    ): void;
}
