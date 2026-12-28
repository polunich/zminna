<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\Hook;

use Polunich\Zminna\Shared\Application\HookCallbacks;

/**
 * adds each callback through `GuardedCallback`
 *
 * @internal
 */
final readonly class GuardedHookCallbacks implements HookCallbacks
{
    public function add(
        string $hookName,
        \Closure $callback,
        int $priority = 10,
        int $argumentCount = 1,
    ): void {
        GuardedCallback::add($hookName, $callback, $priority, $argumentCount);
    }
}
