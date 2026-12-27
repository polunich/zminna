<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain\RangeCoder;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the symbols that may stand at one place of a message, each with a frequency:
 * the greater its share of the frequencies, the fewer digits a symbol takes
 *
 * @internal
 */
final readonly class FrequencyTable
{
    /**
     * by the symbol, the sum of the frequencies before it and its own
     *
     * @var array<array-key, array{int, int}>
     */
    public array $slices;

    /**
     * the symbols in the order of the table,
     * each as many times in a row as its frequency
     *
     * @var list<string>
     */
    public array $places;

    /**
     * @param array<array-key, int> $frequencies by the symbol
     * @param RangeBounds $bounds those of the coder that the table is for
     *
     * @throws \DomainException for frequencies that leave a symbol
     *         no slice of a range: one below one,
     *         and a sum above the least width of the range
     */
    public function __construct(array $frequencies, RangeBounds $bounds)
    {
        $slices = [];
        $places = [];

        foreach ($frequencies as $symbol => $frequency) {
            if ($frequency < 1) {
                throw new \DomainException(sprintf(
                    'the symbol %s has the frequency %s; a frequency is 1 or more.',
                    json_encode((string) $symbol, MessageValue::FLAGS),
                    json_encode($frequency, MessageValue::FLAGS),
                ));
            }

            $slices[$symbol] = [count($places), $frequency];
            array_push($places, ...array_fill(0, $frequency, (string) $symbol));
        }

        if (count($places) > $bounds->leastWidth) {
            throw new \DomainException(sprintf(
                'the frequencies of a table add up to %s; the sum is at most %s for digits of the base %s.',
                json_encode(count($places), MessageValue::FLAGS),
                json_encode($bounds->leastWidth, MessageValue::FLAGS),
                json_encode($bounds->base, MessageValue::FLAGS),
            ));
        }

        $this->slices = $slices;
        $this->places = $places;
    }
}
