<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * the calls to the code of plugins and themes for an answer:
 * of a source, a formatter or a translation plugin.
 * `make()` marks such a call in the call stack:
 * a text that is rendered inside it goes into the answer,
 * not into the text of a filter that runs around the call,
 * so its tags get their values at once.
 * the request goes on after such code throws,
 * so each call leaves the hooks of WordPress as it found them
 *
 * @internal
 */
final readonly class ExtensionCalls
{
    public function __construct(private CurrentHooks $currentHooks) {}

    /**
     * what the call gives, and what it throws
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     */
    public function make(\Closure $call): mixed
    {
        return $this->currentHooks->unwindOnThrow($call);
    }
}
