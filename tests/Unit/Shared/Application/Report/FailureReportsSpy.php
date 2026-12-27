<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application\Report;

use Polunich\Zminna\Shared\Application\Report\Failure;
use Polunich\Zminna\Shared\Application\Report\FailureReports;

/**
 * records the failures that are reported, once or each time alike;
 * the tests of each module extend it with the failures of the module
 *
 * @template F of Failure
 *
 * @implements FailureReports<F>
 */
abstract class FailureReportsSpy implements FailureReports
{
    /**
     * @var list<array{string, F, list<string>}>
     */
    public array $failures = [];

    final public function report(
        string $functionName,
        Failure $failure,
        string ...$arguments,
    ): void {
        $this->failures[] = [$functionName, $failure, array_values($arguments)];
    }

    final public function reportOnce(
        string $functionName,
        Failure $failure,
        string ...$arguments,
    ): void {
        $this->report($functionName, $failure, ...$arguments);
    }

    final public function reportThrown(
        string $functionName,
        Failure $failure,
        \Throwable $error,
    ): void {
        $this->report(
            $functionName,
            $failure,
            get_debug_type($error),
            $error->getMessage(),
        );
    }
}
