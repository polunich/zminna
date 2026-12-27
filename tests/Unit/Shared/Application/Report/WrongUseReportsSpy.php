<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Application\Report;

use Polunich\Zminna\Shared\Application\Report\WrongUse;
use Polunich\Zminna\Shared\Application\Report\WrongUseReports;

/**
 * records the wrong uses that are reported;
 * the tests of each module extend it with the wrong uses of the module
 *
 * @template W of WrongUse
 *
 * @implements WrongUseReports<W>
 */
abstract class WrongUseReportsSpy implements WrongUseReports
{
    /**
     * @var list<array{string, W, list<string>}>
     */
    public array $wrongUses = [];

    final public function report(
        string $functionName,
        WrongUse $wrongUse,
        string ...$arguments,
    ): void {
        $this->wrongUses[] = [
            $functionName,
            $wrongUse,
            array_values($arguments),
        ];
    }

    /**
     * the name of the case, then its arguments
     */
    final public function text(
        WrongUse $wrongUse,
        string ...$arguments,
    ): string {
        return implode(' ', [$wrongUse->name, ...$arguments]);
    }
}
