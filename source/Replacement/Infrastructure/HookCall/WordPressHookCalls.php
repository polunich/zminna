<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\HookCall;

use Polunich\Zminna\Replacement\Application\HookCall\FilterCallback;
use Polunich\Zminna\Replacement\Application\HookCall\HookCalls;
use Polunich\Zminna\Replacement\Application\HookCall\IsolatedHooks;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCalls;
use Polunich\Zminna\Replacement\Domain\HookCall\RunningCallsBuilder;
use Polunich\Zminna\Replacement\Domain\PublicApiHooks;
use Polunich\Zminna\Shared\Application\ExtensionCalls;

/**
 * reads the calls from the runs of the callbacks of a hook
 * and from the functions around them that apply the filter
 * or fire the action: code may run the callbacks without such a function,
 * and `$wp_current_filter` then holds no name for the run
 *
 * @internal
 */
final readonly class WordPressHookCalls implements HookCalls
{
    /**
     * the start of the name of each class of the plugin
     */
    private const NAMESPACE_PREFIX = 'Polunich\Zminna\\';

    /**
     * the method that runs the callbacks of a filter or an action
     */
    private const CALLBACKS_RUN = \WP_Hook::class . '::apply_filters';

    /**
     * by the callback, the key under which WordPress holds it
     * among the others of its priority
     *
     * @var \WeakMap<FilterCallback, string>
     */
    private \WeakMap $keys;

    public function __construct(
        private IsolatedHooks $isolatedHooks,
        private EditRequests $editRequests,
    ) {
        $this->keys = new \WeakMap();
    }

    public function running(): RunningCalls
    {
        $builder = new RunningCallsBuilder();
        $stack = CallStack::frames();

        foreach ($stack as $i => $frame) {
            $object = $frame['object'] ?? null;
            $name = self::name($frame);

            match (true) {
                $name === self::CALLBACKS_RUN
                    => $this->addCall($builder, $stack, $i),
                $name === \WP_Hook::class . '::do_all_hook'
                    => $this->addCallOfAll($builder),
                $object instanceof \Fiber
                    => $builder->addFiber($object, $name !== 'Fiber::start'),
                default => $this->addFunction($builder, $name, $frame),
            };
        }

        return $builder->build();
    }

    public function functionOf(
        ?object $callbacks,
        FilterCallback $callback,
    ): mixed {
        if (!$callbacks instanceof \WP_Hook) {
            return null;
        }

        $priority = $callbacks->has_filter('', $callback);

        if (!is_int($priority)) {
            return null;
        }

        $key = $this->keys[$callback] ??= self::keyOf($callback);
        $entries = $callbacks->callbacks[$priority] ?? null;
        $entry = is_array($entries) ? $entries[$key] ?? null : null;

        return is_array($entry) ? $entry['function'] ?? null : null;
    }

    public function isRunningFirstPriority(?object $callbacks): bool
    {
        return $callbacks instanceof \WP_Hook
            && $callbacks->current_priority() === PHP_INT_MIN;
    }

    public function hasLastCallback(?object $callbacks): bool
    {
        return $callbacks instanceof \WP_Hook
            && ($callbacks->callbacks[PHP_INT_MAX] ?? []) !== [];
    }

    /**
     * the key that WordPress gives the callback in any hook
     */
    private static function keyOf(FilterCallback $callback): string
    {
        $hook = new \WP_Hook();
        $hook->add_filter('', $callback, 0, 1);
        $entries = $hook->callbacks[0] ?? null;

        return is_array($entries) ? (string) array_key_first($entries) : '';
    }

    /**
     * adds the call of a filter or an action
     * whose callbacks run in the call of the index
     *
     * @param list<array{
     *     function: string,
     *     class?: class-string,
     *     object?: object,
     *     args?: list<mixed>,
     * }> $stack
     */
    private function addCall(
        RunningCallsBuilder $builder,
        array $stack,
        int $i,
    ): void {
        [$hookName, $firingFunction] = self::firing($stack, $i);
        $builder->addCall($hookName, $stack[$i]['object'] ?? null);

        if ($hookName !== null && (
            $this->isolatedHooks->contain($hookName) || (
                PublicApiHooks::contain($hookName)
                && str_starts_with($firingFunction, self::NAMESPACE_PREFIX)
            )
        )) {
            $builder->addBoundary(Destination::Elsewhere);
        }
    }

    /**
     * adds the call of the hook that WordPress runs before every other one
     */
    private function addCallOfAll(RunningCallsBuilder $builder): void
    {
        $builder->addCall(IsolatedHooks::ALL, null);

        if ($this->isolatedHooks->contain(IsolatedHooks::ALL)) {
            $builder->addBoundary(Destination::Elsewhere);
        }
    }

    /**
     * adds a function or a method that runs no callbacks.
     * a class that extends `WP_Block` calls the method of `WP_Block`
     * to render a block, so that the method alone counts
     *
     * @param array{
     *     function: string,
     *     class?: class-string,
     *     object?: object,
     *     args?: list<mixed>,
     * } $frame
     */
    private function addFunction(
        RunningCallsBuilder $builder,
        string $name,
        array $frame,
    ): void {
        if (!str_starts_with($name, self::NAMESPACE_PREFIX)) {
            $builder->addFunctionOfOtherCode();
        }

        match (true) {
            $name === 'do_shortcode_tag',
            $name === \WP_Block::class . '::render' => $builder->addRendering(),
            $name === 'do_shortcodes_in_html_tags'
                => $builder->addSearchInHtmlTags(),
            $name === ExtensionCalls::class . '::make'
                => $builder->addBoundary(Destination::Elsewhere),
            $this->editRequests->contain($frame)
                => $builder->addBoundary(Destination::Page),
            str_ends_with($name, '::__destruct') => $builder->addDestructor(),
            default => null,
        };
    }

    /**
     * the hook whose callbacks run in the call of the index,
     * and the function that applies the filter or fires the action
     * by a call of `apply_filters()` or another function of hooks,
     * or '' where no function does;
     * null and '' where code runs the callbacks by hand.
     * WordPress runs them in such a function of hooks,
     * with nothing but methods between the two.
     * where code runs them by hand, another function comes first, or none,
     * or the run of the callbacks of another hook
     *
     * @param list<array{
     *     function: string,
     *     class?: class-string,
     *     object?: object,
     *     args?: list<mixed>,
     * }> $stack
     *
     * @return array{string|null, string}
     */
    private static function firing(array $stack, int $i): array
    {
        do {
            $i++;
            $frame = $stack[$i] ?? null;

            if (
                $frame === null
                || self::name($frame) === self::CALLBACKS_RUN
            ) {
                return [null, ''];
            }
        } while (isset($frame['class']));

        $hookName = $frame['args'][0] ?? null;

        return is_string($hookName) && self::namesHook($frame['function'])
            ? [$hookName, self::name($stack[$i + 1] ?? ['function' => ''])]
            : [null, ''];
    }

    /**
     * whether the function runs the callbacks of the hook
     * that its first argument names
     */
    private static function namesHook(string $function): bool
    {
        return $function === 'apply_filters'
            || $function === 'apply_filters_ref_array'
            || $function === 'do_action'
            || $function === 'do_action_ref_array';
    }

    /**
     * the name of the function, or of the class and the method
     *
     * @param array{function: string, class?: class-string, ...} $frame
     */
    private static function name(array $frame): string
    {
        return isset($frame['class'])
            ? $frame['class'] . '::' . $frame['function']
            : $frame['function'];
    }
}
