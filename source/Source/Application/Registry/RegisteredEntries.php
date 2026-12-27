<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Shared\Application\ExtensionCalls;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Shared\Application\RecursionGuard;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Report\Failure;
use Polunich\Zminna\Source\Application\Report\FailureReports;
use Polunich\Zminna\Source\Application\Report\WrongUse;
use Polunich\Zminna\Source\Application\Report\WrongUseReports;
use Polunich\Zminna\Source\Application\Source;
use Polunich\Zminna\Source\Domain\Names;

/**
 * the sources and the formatters by name:
 * the built-in ones and those that plugins and themes register
 * on the action `zminna_register`,
 * which fires once, when a request first needs a source or a formatter.
 * it gives each isolated (`IsolatedSource`, `IsolatedFormatter`),
 * so that no other code calls a source or a formatter by itself
 *
 * @internal
 */
final class RegisteredEntries
{
    /**
     * @var NamedEntries<IsolatedSource>
     */
    private readonly NamedEntries $sources;

    /**
     * @var NamedEntries<IsolatedFormatter>
     */
    private readonly NamedEntries $formatters;

    /**
     * the formatters by name,
     * in the order that the filter `zminna_formatters` gives,
     * or null before it is applied
     *
     * @var array<string, IsolatedFormatter>|null
     */
    private ?array $filteredFormatters = null;

    private bool $hasRegistered = false;

    private bool $isRegistering = false;

    /**
     * the isolated formatter of each formatter, the same one in each call:
     * it is the key under which the declarations of the formatter are kept
     *
     * @var \WeakMap<Formatter, IsolatedFormatter>
     */
    private readonly \WeakMap $isolatedFormatters;

    private readonly Names $names;

    private readonly RecursionGuard $recursionGuard;

    /**
     * @param list<Source> $builtInSources
     * @param list<Formatter> $builtInFormatters
     *
     * @throws \LogicException when a built-in source or formatter
     *         has a name that none of them may have (`Names`),
     *         or the name of another
     */
    public function __construct(
        private readonly Lifecycle $lifecycle,
        private readonly RegistrationHooks $hooks,
        private readonly ExtensionCalls $extensionCalls,
        private readonly WrongUseReports $wrongUseReports,
        private readonly FailureReports $failureReports,
        array $builtInSources,
        array $builtInFormatters = [],
    ) {
        $this->names = new Names();
        $this->recursionGuard = new RecursionGuard();
        $this->isolatedFormatters = new \WeakMap();
        $this->sources = new NamedEntries(
            EntryKind::source(),
            $this->names,
            $wrongUseReports,
            $failureReports,
            array_map(
                fn(Source $source): IsolatedSource
                    => new IsolatedSource($source, $this->extensionCalls),
                $builtInSources,
            ),
        );
        $this->formatters = new NamedEntries(
            EntryKind::formatter(),
            $this->names,
            $wrongUseReports,
            $failureReports,
            array_map($this->isolatedFormatter(...), $builtInFormatters),
        );
    }

    /**
     * the sources by name, or null before the end of the action `init`.
     * the first call of this or of `formatters()`
     * fires the action `zminna_register`;
     * when a listener throws, the listeners after it do not run,
     * and what was registered until then stays
     *
     * @return array<string, IsolatedSource>|null
     */
    public function sources(): ?array
    {
        return $this->registerOnce(__METHOD__) ? $this->sources->all() : null;
    }

    /**
     * the formatters by name, in the order that the filter `zminna_formatters`
     * gives them, applied once in a request;
     * null before the end of the action `init`.
     * a listener of `zminna_register` or a callback of the filter
     * that needs a formatter, as one that renders a title with a tag does,
     * gets those registered so far,
     * and the filter still runs once every listener has registered
     *
     * @return array<array-key, IsolatedFormatter>|null a name
     *         such as `5` is an integer key, as PHP turns it into one
     */
    public function formatters(): ?array
    {
        if (!$this->registerOnce(__METHOD__)) {
            return null;
        }

        if ($this->isRegistering) {
            return $this->formatters->all();
        }

        return $this->filteredFormatters ?? $this->recursionGuard->call(
            'filter',
            $this->filterFormatters(...),
            $this->formatters->all(...),
        );
    }

    /**
     * registers the source,
     * or refuses it as `Registry::registerSource()` says
     */
    public function registerSource(Source $source): void
    {
        $this->register(
            $this->sources,
            new IsolatedSource($source, $this->extensionCalls),
        );
    }

    /**
     * registers the formatter,
     * or refuses it as `Registry::registerFormatter()` says
     */
    public function registerFormatter(Formatter $formatter): void
    {
        $this->register(
            $this->formatters,
            $this->isolatedFormatter($formatter),
        );
    }

    /**
     * @template T of Named
     *
     * @param NamedEntries<T> $entries
     * @param T $entry
     */
    private function register(NamedEntries $entries, Named $entry): void
    {
        if ($this->isRegistering) {
            $entries->register($entry);
        } else {
            $entries->refuseLate($entry);
        }
    }

    /**
     * fires the action `zminna_register` at the first call
     * after the end of the action `init`, and tells whether `init` has ended.
     * a call before that is not reported here,
     * since only its caller knows which function was used too early
     *
     * @param string $functionName the function
     *        that needs the sources or the formatters
     */
    private function registerOnce(string $functionName): bool
    {
        if (!$this->lifecycle->hasCompletedInit()) {
            return false;
        }

        if ($this->hasRegistered) {
            return true;
        }

        $this->hasRegistered = true;
        $this->isRegistering = true;

        try {
            $this->hooks->fireRegister(new Registry($this));
        } catch (\Throwable $error) {
            $this->failureReports->reportThrown(
                $functionName,
                Failure::ListenerThrew,
                $error,
            );
        } finally {
            $this->isRegistering = false;
        }

        return true;
    }

    /**
     * the formatters that the filter returns,
     * kept once it ends without an exception
     *
     * @return array<string, IsolatedFormatter>
     */
    private function filterFormatters(): array
    {
        $this->filteredFormatters = $this->filtered();

        return $this->filteredFormatters;
    }

    /**
     * the formatters that the filter `zminna_formatters` returns
     * for the built-in and the custom ones, by name,
     * each under a name that a formatter may have and that no other holds.
     * an entry of another kind is left out,
     * and a result that is no array leaves the formatters as they were.
     * an entry whose name throws is left out as well,
     * and reported as a formatter that throws
     *
     * @return array<string, IsolatedFormatter>
     */
    private function filtered(): array
    {
        $registered = $this->formatters->all();
        $given = $this->hooks->formatters(array_map(
            static fn(IsolatedFormatter $isolated): Formatter
                => $isolated->formatter(),
            array_values($registered),
        ));

        if (!is_array($given)) {
            $this->reportFilter(
                WrongUse::NonArrayFormatters,
                get_debug_type($given),
            );

            return $registered;
        }

        $formatters = [];

        foreach ($given as $formatter) {
            if (!$formatter instanceof Formatter) {
                $this->reportFilter(
                    WrongUse::InvalidFormattersEntry,
                    get_debug_type($formatter),
                );

                continue;
            }

            $isolatedFormatter = $this->isolatedFormatter($formatter);
            $name = $this->formatters->nameOf($isolatedFormatter);

            if ($name === null) {
                continue;
            }

            if (isset($formatters[$name])) {
                $this->reportFilter(
                    WrongUse::RepeatedFormattersEntry,
                    get_debug_type($formatter),
                    $name,
                );

                continue;
            }

            if (!$this->names->accepts($name)) {
                $this->reportFilter(
                    WrongUse::InvalidFormattersEntryName,
                    get_debug_type($formatter),
                    $name,
                );

                continue;
            }

            $formatters[$name] = $isolatedFormatter;
        }

        return $formatters;
    }

    private function reportFilter(
        WrongUse $wrongUse,
        string ...$arguments,
    ): void {
        $this->wrongUseReports->report(
            __CLASS__ . '::formatters',
            $wrongUse,
            ...$arguments,
        );
    }

    private function isolatedFormatter(Formatter $formatter): IsolatedFormatter
    {
        return $this->isolatedFormatters[$formatter]
            ??= new IsolatedFormatter($formatter, $this->extensionCalls);
    }
}
