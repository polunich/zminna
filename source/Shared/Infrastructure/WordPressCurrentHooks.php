<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure;

use Polunich\Zminna\Shared\Application\CurrentHooks;

/**
 * the stack that WordPress keeps in the global `$wp_current_filter`
 * and reads in `current_filter()`, `doing_filter()` and `doing_action()`.
 * WordPress takes a hook off it only when the callbacks of the hook return,
 * so a hook whose callback throws stays on it once the error is caught.
 * the counters that `WP_Hook` keeps of its own runs are private and stay raised
 *
 * @internal
 */
final readonly class WordPressCurrentHooks implements CurrentHooks
{
    /**
     * the stack is cut after a throw alone: a call that returns
     * left it as it was, and where fibers run hooks in turn
     * a cut would take the hooks of another fiber off
     */
    public function unwindOnThrow(\Closure $call): mixed
    {
        $count = count(self::hooks());

        try {
            return $call();
        } catch (\Throwable $error) {
            self::cutTo($count);

            throw $error;
        }
    }

    private static function cutTo(int $count): void
    {
        $hooks = self::hooks();

        if (count($hooks) > $count) {
            $GLOBALS['wp_current_filter'] = array_slice($hooks, 0, $count);
        }
    }

    /**
     * @return list<mixed>
     */
    private static function hooks(): array
    {
        $hooks = $GLOBALS['wp_current_filter'] ?? [];

        return is_array($hooks) ? array_values($hooks) : [];
    }
}
