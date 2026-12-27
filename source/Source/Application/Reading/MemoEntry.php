<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

use Polunich\Zminna\Source\Domain\Lookup\Result;

/**
 * the place of one result in the memo, with the arguments that it is for.
 * whoever reads the result takes the place before the read:
 * a change announced meanwhile takes the place out of the memo,
 * and the result, which may be older than the change, reaches nobody else
 *
 * @internal
 */
final class MemoEntry
{
    private ?Result $result = null;

    /**
     * @param array<string, string> $arguments sorted by name
     */
    public function __construct(public readonly array $arguments) {}

    /**
     * the result, or null before it is remembered
     */
    public function result(): ?Result
    {
        return $this->result;
    }

    public function remember(Result $result): void
    {
        $this->result = $result;
    }
}
