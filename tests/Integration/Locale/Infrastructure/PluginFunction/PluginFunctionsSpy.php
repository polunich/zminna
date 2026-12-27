<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction;

use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;

/**
 * the functions of a plugin that a test declares, by their names,
 * each answering through its closure;
 * it records each call with its arguments
 */
final class PluginFunctionsSpy implements PluginFunctions
{
    /**
     * @var list<array{string, list<mixed>}>
     */
    public array $calls = [];

    /**
     * @param array<string, \Closure> $functions
     */
    public function __construct(private readonly array $functions = []) {}

    public function has(string $name): bool
    {
        return isset($this->functions[$name]);
    }

    public function call(string $name, mixed ...$arguments): mixed
    {
        if (!isset($this->functions[$name])) {
            throw new \LogicException(sprintf(
                'the test declares no function %s.',
                $name,
            ));
        }

        $this->calls[] = [$name, array_values($arguments)];

        return ($this->functions[$name])(...$arguments);
    }
}
