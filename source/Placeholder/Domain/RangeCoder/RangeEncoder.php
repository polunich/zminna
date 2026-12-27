<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain\RangeCoder;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * writes symbols as digits by range coding:
 * each symbol takes a slice of a range in proportion to its frequency,
 * so that a likely one takes a part of a digit,
 * and the digits name a number inside the last slice
 *
 * @internal
 */
final class RangeEncoder
{
    /** @var list<int> */
    private array $digits = [];

    private int $low = 0;

    private int $width;

    public function __construct(private readonly RangeBounds $bounds)
    {
        $this->width = $bounds->initialWidth;
    }

    /**
     * @throws \DomainException for a symbol that the table does not hold,
     *         which has no slice of the range
     */
    public function encode(FrequencyTable $table, string ...$symbols): void
    {
        $total = count($table->places);

        foreach ($symbols as $symbol) {
            if (!isset($table->slices[$symbol])) {
                throw new \DomainException(sprintf(
                    'the symbol %s has no frequency among the symbols %s.',
                    json_encode($symbol, MessageValue::FLAGS),
                    json_encode(
                        implode('', array_keys($table->slices)),
                        MessageValue::FLAGS,
                    ),
                ));
            }

            [$before, $frequency] = $table->slices[$symbol];
            $unit = intdiv($this->width, $total);
            $this->low += $unit * $before;
            $this->width = $unit * $frequency;

            while ($this->width < $this->bounds->leastWidth) {
                $this->writeDigit();
                $this->width *= $this->bounds->base;
            }
        }
    }

    /**
     * writes the symbols with one of the tables:
     * the one with which its name and the symbols take the fewest digits,
     * or among such ones leave the widest range for the next symbols,
     * and the first among equals.
     * the name comes first, so that the decoder reads it
     * and knows the table of the symbols
     *
     * @param FrequencyTable $names the table of the names
     * @param non-empty-array<string, FrequencyTable> $tablesByName
     *
     * @throws \DomainException where none of the tables holds every symbol
     */
    public function encodeWithShortest(
        FrequencyTable $names,
        array $tablesByName,
        string ...$symbols,
    ): void {
        $shortest = array_key_first($tablesByName);
        $fewest = PHP_INT_MAX;
        $widest = 0;

        foreach ($tablesByName as $name => $table) {
            [$digitCount, $width] = $this->taken(
                $table,
                $symbols,
                ...$this->taken($names, [$name], 0, $this->width),
            );

            if (
                $width > 0 && (
                    $digitCount < $fewest
                    || ($digitCount === $fewest && $width > $widest)
                )
            ) {
                $shortest = $name;
                $fewest = $digitCount;
                $widest = $width;
            }
        }

        $this->encode($names, $shortest);
        $this->encode($tablesByName[$shortest], ...$symbols);
    }

    /**
     * the count of digits once the symbols are written too,
     * and the width of the range that they leave, as `encode()` narrows it;
     * a width of zero for a symbol that the table does not hold
     *
     * @param array<array-key, string> $symbols
     *
     * @return array{int, int}
     */
    private function taken(
        FrequencyTable $table,
        array $symbols,
        int $digitCount,
        int $width,
    ): array {
        $total = count($table->places);
        $slices = $table->slices;

        foreach ($symbols as $symbol) {
            $width = intdiv($width, $total) * ($slices[$symbol][1] ?? 0);

            if ($width === 0) {
                break;
            }

            while ($width < $this->bounds->leastWidth) {
                $digitCount++;
                $width *= $this->bounds->base;
            }
        }

        return [$digitCount, $width];
    }

    /**
     * the digits of all symbols, without the zeros at their end:
     * a decoder reads zeros after the last digit
     *
     * @return list<int>
     */
    public function finalize(): array
    {
        $number = $this->low;

        // the number inside the last slice that ends in the most zeros
        for (
            $unit = $this->bounds->base;
            $unit <= $this->bounds->initialWidth;
            $unit *= $this->bounds->base
        ) {
            $rounded = intdiv($this->low + $unit - 1, $unit) * $unit;

            if ($rounded >= $this->low + $this->width) {
                break;
            }

            $number = $rounded;
        }

        $this->low = $number;

        while ($this->low > 0) {
            $this->writeDigit();
        }

        while (end($this->digits) === 0) {
            array_pop($this->digits);
        }

        return $this->digits;
    }

    private function writeDigit(): void
    {
        $digit = intdiv($this->low, $this->bounds->leastWidth);

        if ($digit >= $this->bounds->base) {
            $digit -= $this->bounds->base;
            $this->carry();
        }

        $this->digits[] = $digit;
        $this->low = $this->low % $this->bounds->leastWidth
            * $this->bounds->base;
    }

    /**
     * adds one to the number that the digits written so far name.
     * the carry never goes past the first digit:
     * every range lies inside the initial one
     */
    private function carry(): void
    {
        $digit = array_pop($this->digits);
        $fullCount = 0;

        while ($digit === $this->bounds->base - 1) {
            $digit = array_pop($this->digits);
            $fullCount++;
        }

        array_push(
            $this->digits,
            (int) $digit + 1,
            ...array_fill(0, $fullCount, 0),
        );
    }
}
