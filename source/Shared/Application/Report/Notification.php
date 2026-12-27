<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application\Report;

use Polunich\Zminna\Shared\Application\Lifecycle;

/**
 * the wrong uses that a use case finds in what its caller gives it,
 * each with the arguments that its case names.
 * the caller presents them in the terms of its interface.
 * each module has a notification of its own wrong uses
 *
 * @internal
 *
 * @template W of WrongUse
 */
abstract class Notification
{
    /**
     * @var list<array{W, list<string>}>
     */
    private array $wrongUses = [];

    private bool $hasEarlyRead = false;

    /**
     * @param W $wrongUse
     */
    final public function add(WrongUse $wrongUse, string ...$arguments): void
    {
        $this->wrongUses[] = [$wrongUse, array_values($arguments)];
    }

    /**
     * notes a wrong use when the action `init` has not ended yet
     */
    final public function requireInit(Lifecycle $lifecycle): void
    {
        if (!$lifecycle->hasCompletedInit()) {
            $this->addEarlyRead();
        }
    }

    /**
     * notes a read before the end of the action `init`, once for the use case,
     * however many reads it makes
     */
    final public function addEarlyRead(): void
    {
        if (!$this->hasEarlyRead) {
            $this->hasEarlyRead = true;
            $this->add($this->earlyRead());
        }
    }

    /**
     * whether a read before the end of the action `init` was noted
     */
    final public function hasEarlyRead(): bool
    {
        return $this->hasEarlyRead;
    }

    /**
     * the wrong uses in the order found, each with its arguments
     *
     * @return list<array{W, list<string>}>
     */
    final public function wrongUses(): array
    {
        return $this->wrongUses;
    }

    /**
     * reports each wrong use for the function that was used wrongly
     *
     * @param WrongUseReports<W> $reports
     */
    final public function reportThrough(
        WrongUseReports $reports,
        string $functionName,
    ): void {
        foreach ($this->wrongUses as [$wrongUse, $arguments]) {
            $reports->report($functionName, $wrongUse, ...$arguments);
        }
    }

    /**
     * the case of the module for a read before the end of the action `init`
     *
     * @return W
     */
    abstract protected function earlyRead(): WrongUse;
}
