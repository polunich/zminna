<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain\RangeCoder;

/**
 * reads the symbols that `RangeEncoder` wrote, one after another,
 * each with the table that it was written with
 *
 * @internal
 */
final class RangeDecoder
{
    private int $offset = 0;

    /** the number that the digits name, from the start of the range */
    private int $number = 0;

    private int $width;

    /**
     * @param list<int> $digits
     */
    public function __construct(
        private readonly array $digits,
        private readonly RangeBounds $bounds,
    ) {
        $this->width = $bounds->initialWidth;

        for (
            $unit = $this->width;
            $unit > 1;
            $unit = intdiv($unit, $this->bounds->base)
        ) {
            $this->readDigit();
        }
    }

    public function decode(FrequencyTable $table): string
    {
        $total = count($table->places);
        $unit = intdiv($this->width, $total);
        // no number of the encoder lies past the last slice,
        // in what the division leaves: there the last symbol is read
        $symbol = $table->places[
            min(intdiv($this->number, $unit), $total - 1)
        ];
        [$before, $frequency] = $table->slices[$symbol];
        $this->number -= $unit * $before;
        $this->width = $unit * $frequency;

        while ($this->width < $this->bounds->leastWidth) {
            $this->readDigit();
            $this->width *= $this->bounds->base;
        }

        return $symbol;
    }

    /**
     * the symbols up to the one that ends them, joined, without it
     */
    public function decodeUntil(string $end, FrequencyTable $table): string
    {
        $text = '';

        while (($symbol = $this->decode($table)) !== $end) {
            $text .= $symbol;
        }

        return $text;
    }

    private function readDigit(): void
    {
        $this->number = $this->number * $this->bounds->base
            + ($this->digits[$this->offset++] ?? 0);
    }
}
