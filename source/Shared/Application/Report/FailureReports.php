<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application\Report;

/**
 * tells the owner of the site of a failure,
 * in the words of the module that met it.
 * each module has the reports of its own failures
 *
 * @internal
 *
 * @template F of Failure
 */
interface FailureReports
{
    /**
     * @param string $functionName the function that failed
     * @param F $failure
     * @param string ...$arguments the arguments that the case names
     */
    public function report(
        string $functionName,
        Failure $failure,
        string ...$arguments,
    ): void;

    /**
     * reports the failure as `report()` does,
     * once in a request for the same arguments,
     * whichever function meets it
     *
     * @param string $functionName the function that failed
     * @param F $failure
     * @param string ...$arguments the arguments that the case names
     */
    public function reportOnce(
        string $functionName,
        Failure $failure,
        string ...$arguments,
    ): void;

    /**
     * reports an error that other code threw, as `report()` does:
     * the arguments of the case are the type and the message of the error
     *
     * @param string $functionName the function that failed
     * @param F $failure
     */
    public function reportThrown(
        string $functionName,
        Failure $failure,
        \Throwable $error,
    ): void;
}
