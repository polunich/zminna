<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain\RangeCoder;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the bounds between which the width of the range of a range coder stays,
 * by the base of its digits: a range below the least width takes a digit,
 * which makes it wider by the base
 *
 * @internal
 */
final readonly class RangeBounds
{
    /**
     * the least width of the range between two symbols,
     * and so the greatest sum that the frequencies of a table may have:
     * each symbol has to get a slice of the narrowest range.
     * the further the sum is below it, the closer a slice is to its share
     */
    public int $leastWidth;

    /**
     * the width of the range before the first symbol,
     * small enough that twice of it is an integer of 32 bits
     */
    public int $initialWidth;

    /**
     * @throws \DomainException for a base whose range is no integer
     *         of 32 bits when doubled, or that has no digit but the zero
     */
    public function __construct(public int $base)
    {
        if ($base < 2 || 2 * $base ** 5 > 0x7FFFFFFF) {
            throw new \DomainException(sprintf(
                'the base of the digits is %s; a base is 2 to 63.',
                json_encode($base, MessageValue::FLAGS),
            ));
        }

        $this->leastWidth = $base ** 4;
        $this->initialWidth = $this->leastWidth * $base;
    }
}
