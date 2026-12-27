<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application\Report;

/**
 * tells the author of a plugin or a theme
 * of a wrong use of the public API, in the words of the module that found it.
 * each module has the reports of its own wrong uses
 *
 * @internal
 *
 * @template W of WrongUse
 */
interface WrongUseReports
{
    /**
     * @param string $functionName the function that was used wrongly
     * @param W $wrongUse
     * @param string ...$arguments the arguments that the case names
     */
    public function report(
        string $functionName,
        WrongUse $wrongUse,
        string ...$arguments,
    ): void;

    /**
     * the message of the wrong use as plain text
     *
     * @param W $wrongUse
     * @param string ...$arguments the arguments that the case names
     */
    public function text(WrongUse $wrongUse, string ...$arguments): string;
}
