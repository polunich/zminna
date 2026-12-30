<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Application;

use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Hooks;
use Polunich\Zminna\Source\Application\Registry\RegistrationHooks;
use Polunich\Zminna\Source\Application\Registry\Registry;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

/**
 * answers through the hooks as a site would, from its properties,
 * and records what the hooks are given
 */
final class HooksSpy implements Hooks, RegistrationHooks
{
    /**
     * @var list<\Closure(Registry): void>
     */
    public array $listeners = [];

    public int $fireRegisterCount = 0;

    /**
     * what the filter of formatters makes of the formatters that it gets;
     * by default it gives them back
     *
     * @var (\Closure(list<Formatter>): mixed)|null
     */
    public ?\Closure $formatters = null;

    /**
     * @var list<list<Formatter>>
     */
    public array $formattersArguments = [];

    /**
     * what the filter of values makes of its arguments;
     * by default it gives back the text
     *
     * @var (\Closure(
     *     string,
     *     string|object,
     *     string,
     *     ArgumentSet,
     *     PageLocale,
     * ): mixed)|null
     */
    public ?\Closure $valueText = null;

    /**
     * @var list<array{
     *     string,
     *     string|object,
     *     string,
     *     ArgumentSet,
     *     PageLocale,
     * }>
     */
    public array $valueTextArguments = [];

    /**
     * what the filter of the request data returns,
     * a closure that makes it of the query parameters,
     * or null for those that it gets
     */
    public mixed $requestData = null;

    /**
     * @var list<array<string, string>>
     */
    public array $requestDataArguments = [];

    public int $requestDataCallCount = 0;

    /**
     * @var list<array{string, list<ArgumentSet>|null}>
     */
    public array $valuesChanged = [];

    /**
     * what runs where WordPress would run the listeners
     * of the action of changed values
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $valuesChangedListener = null;

    public function fireRegister(Registry $registry): void
    {
        $this->fireRegisterCount++;

        foreach ($this->listeners as $listener) {
            $listener($registry);
        }
    }

    public function formatters(array $formatters): mixed
    {
        $this->formattersArguments[] = $formatters;

        return $this->formatters === null
            ? $formatters
            : ($this->formatters)($formatters);
    }

    public function valueText(
        string $valueText,
        string|object $value,
        string $source,
        ArgumentSet $argumentSet,
        PageLocale $pageLocale,
    ): mixed {
        $arguments = [$valueText, $value, $source, $argumentSet, $pageLocale];
        $this->valueTextArguments[] = $arguments;

        return $this->valueText === null
            ? $valueText
            : ($this->valueText)(...$arguments);
    }

    public function requestData(array $queryParameters): mixed
    {
        $this->requestDataCallCount++;
        $this->requestDataArguments[] = $queryParameters;

        return $this->requestData instanceof \Closure
            ? ($this->requestData)($queryParameters)
            : $this->requestData ?? $queryParameters;
    }

    public function fireValuesChanged(
        string $source,
        ?array $argumentSets,
    ): void {
        $this->valuesChanged[] = [$source, $argumentSets];

        if ($this->valuesChangedListener !== null) {
            ($this->valuesChangedListener)();
        }
    }
}
