<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application;

/**
 * keeps a call from running inside itself, where it would never end:
 * the code of a plugin or a theme that it runs may lead to the same call.
 * a call that waits in another fiber runs beside this one, as the parts
 * of a page do whose fibers wait for one value
 *
 * @internal
 */
final class RecursionGuard
{
    /**
     * in how many fibers the same call may be in progress at once.
     * code that waits for a task that makes the call again
     * starts one fiber after another, and only their number tells them
     * from the parts of a page, so a bound ends them:
     * more than the parts of a page that wait at once,
     * and few enough for the memory of a site. a read of a source
     * that waits takes some tens of KB, so a hundred of them
     * take a few of the 40 MB that WordPress gives a site by default
     */
    private const MAX_FIBERS = 100;

    /**
     * the fibers that each call is in progress in, by its key;
     * null stands for the code outside every fiber
     *
     * @var array<string, list<\Fiber<mixed, mixed, mixed, mixed>|null>>
     */
    private array $fibers = [];

    /**
     * what the call gives, or what the other one gives
     * where the call would run inside itself
     * or is in progress in `MAX_FIBERS` fibers already
     *
     * @template T
     *
     * @param string $key names the call: calls of one key count as the same
     * @param \Closure(): T $call
     * @param \Closure(): T $insideItself
     *
     * @return T
     */
    public function call(
        string $key,
        \Closure $call,
        \Closure $insideItself,
    ): mixed {
        $fiber = \Fiber::getCurrent();
        $fibers = $this->fibers[$key] ?? [];

        if (
            in_array($fiber, $fibers, true)
            || count($fibers) >= self::MAX_FIBERS
        ) {
            return $insideItself();
        }

        $this->fibers[$key] = [...$fibers, $fiber];

        try {
            return $call();
        } finally {
            $this->end($key, $fiber);
        }
    }

    /**
     * @param \Fiber<mixed, mixed, mixed, mixed>|null $fiber
     */
    private function end(string $key, ?\Fiber $fiber): void
    {
        $others = array_values(array_filter(
            $this->fibers[$key] ?? [],
            static fn(?\Fiber $other): bool => $other !== $fiber,
        ));

        if ($others === []) {
            unset($this->fibers[$key]);
        } else {
            $this->fibers[$key] = $others;
        }
    }
}
