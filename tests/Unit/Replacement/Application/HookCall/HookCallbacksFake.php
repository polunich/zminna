<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;

/**
 * the callbacks of a hook, which the calls of the hook share,
 * as a test sets them
 */
final class HookCallbacksFake
{
    /**
     * what runs in place of each `FilterCallback` that the hook holds
     *
     * @var \WeakMap<FilterCallback, mixed>
     */
    public \WeakMap $functions;

    public bool $isRunningFirstPriority = false;

    /**
     * whether a callback of the last priority is left
     */
    public bool $hasLast = false;

    /**
     * @param FilterCallback ...$callbacks those that the hook runs itself
     */
    public function __construct(FilterCallback ...$callbacks)
    {
        $this->functions = new \WeakMap();

        foreach ($callbacks as $callback) {
            $this->functions[$callback] = $callback;
        }
    }
}
