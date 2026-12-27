<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\HookCall;

/**
 * the call stack of PHP. WordPress keeps lists of its own,
 * of the filters that it applies (`$wp_current_filter`)
 * and of the requests that it dispatches (`WP_REST_Server::is_dispatching()`),
 * but an error in a callback, once caught, leaves the stopped call in them
 *
 * @internal
 */
final readonly class CallStack
{
    /**
     * the calls in progress as PHP describes them, the innermost first
     *
     * @return list<array{
     *     function: string,
     *     class?: class-string,
     *     object?: object,
     *     args?: list<mixed>,
     * }>
     */
    public static function frames(): array
    {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
        return debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT);
    }
}
