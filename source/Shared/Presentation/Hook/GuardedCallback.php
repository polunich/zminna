<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Presentation\Hook;

/**
 * adds a callback to an action or a filter
 * so that WordPress does not pass over it.
 * where the only callback of a priority removes itself while it runs
 * and a callback of a lower priority stays,
 * WordPress passes over the priority that follows
 * (`WP_Hook::resort_active_iterations()`):
 * a callback that changes nothing stands there in place of the one that counts.
 * nothing stands before the first priority, `PHP_INT_MIN`
 *
 * @internal
 */
final class GuardedCallback
{
    /**
     * @param int $priority by default that of `add_filter()`
     */
    public static function add(
        string $hookName,
        callable $callback,
        int $priority = 10,
        int $acceptedArguments = 1,
    ): void {
        if ($priority > PHP_INT_MIN) {
            // by its name, so that WordPress keeps it once
            add_filter($hookName, self::class . '::pass', $priority - 1);
        }

        add_filter($hookName, $callback, $priority, $acceptedArguments);
    }

    public static function pass(mixed $value = null): mixed
    {
        return $value;
    }
}
