<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\PluginFunction;

/**
 * the functions and static methods that the translation plugins declare,
 * by their names, such as `pll_languages_list` or `WPGlobus::Config`.
 * a plugin that is not active declares none of them
 *
 * @internal
 */
interface PluginFunctions
{
    /**
     * whether the function or the static method is declared
     */
    public function has(string $name): bool;

    /**
     * what the function or the static method returns for the arguments,
     * a value of any type
     *
     * @throws \LogicException when it is not declared
     */
    public function call(string $name, mixed ...$arguments): mixed;
}
