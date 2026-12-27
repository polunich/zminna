<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\HookCall;

use Polunich\Zminna\Replacement\Application\DisplayFilters;
use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\HookCall\RenderingFilters;

/**
 * the hooks whose callbacks use the texts that they render
 * apart from the text of the page, as in a log,
 * so that such a text has its values also while a filter of a text runs.
 * a site changes them through the filter `zminna_isolated_hooks`
 *
 * @internal
 */
final class IsolatedHooks
{
    /**
     * the hook that WordPress runs for every other one,
     * whose callbacks give nothing back
     */
    public const ALL = 'all';

    /**
     * the hooks by which WordPress reports a mistake in code,
     * to a plugin that logs such mistakes,
     * those by which it determines and switches its locale,
     * and the one by which it tells of every hook
     */
    public const DEFAULT_NAMES = [
        self::ALL,
        'change_locale',
        'deprecated_argument_run',
        'deprecated_class_run',
        'deprecated_constructor_run',
        'deprecated_file_included',
        'deprecated_function_run',
        'deprecated_hook_run',
        'determine_locale',
        'doing_it_wrong_run',
        'locale',
        'pre_determine_locale',
        'restore_previous_locale',
        'switch_locale',
        'wp_trigger_error_always_run',
        'wp_trigger_error_run',
    ];

    /**
     * those of `DEFAULT_NAMES` until the names are read
     *
     * @var array<string, true>
     */
    private array $names;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly WrongUseReports $wrongUseReports,
        private readonly DisplayFilters $displayFilters,
    ) {
        $this->names = array_fill_keys(self::DEFAULT_NAMES, true);
    }

    /**
     * reads the names for the rest of the request,
     * to be called when plugins and the theme have added their callbacks:
     * a name that a later callback would add never counts
     */
    public function read(): void
    {
        $this->names = $this->filtered();
    }

    public function contain(string $hookName): bool
    {
        return isset($this->names[$hookName]);
    }

    /**
     * the names that the filter returns.
     * a filter that returns no array leaves the default,
     * and an entry that is no name or names the filter of a text of the page
     * is left out
     *
     * @return array<string, true>
     */
    private function filtered(): array
    {
        $filtered = $this->hooks->isolatedHooks(self::DEFAULT_NAMES);

        if (!is_array($filtered)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonArrayIsolatedHooks,
                get_debug_type($filtered),
            );

            return $this->names;
        }

        $names = [];
        $valueHoldingHookNames = $this->displayFilters
            ->valueHoldingHookNames();

        foreach ($filtered as $name) {
            if (
                is_string($name)
                && $name !== ''
                && !in_array($name, $valueHoldingHookNames, true)
                && !RenderingFilters::contain($name)
            ) {
                $names[$name] = true;

                continue;
            }

            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::InvalidIsolatedHooksEntry,
                is_string($name) ? $name : get_debug_type($name),
            );
        }

        return $names;
    }
}
