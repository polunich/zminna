<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * the stack of the hooks that WordPress runs at the moment, the innermost last
 *
 * @internal
 */
interface CurrentHooks
{
    /**
     * what the call gives. what it throws passes on,
     * once the hooks that started inside the call are off the stack:
     * code that catches the error finds the stack as it was before the call
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public function unwindOnThrow(\Closure $call): mixed;
}
