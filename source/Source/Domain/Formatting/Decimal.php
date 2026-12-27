<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain\Formatting;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * a number as a decimal string, such as `-1234.50`:
 * a typed value that the formatter `number` turns into text.
 * it keeps every digit, where a float holds 2.345 as 2.34500000000000019...
 * and rounds it unlike the decimal
 *
 * @api
 */
final readonly class Decimal
{
    private const DECIMAL = '/\A-?[0-9]+(?:\.[0-9]+)?\z/';

    /**
     * @api
     *
     * @throws \InvalidArgumentException when the text is not a decimal
     */
    public function __construct(private string $decimal)
    {
        if (!self::isDecimal($decimal)) {
            throw new \InvalidArgumentException(sprintf(
                '%s is not a decimal, such as "-1234.50".',
                json_encode($decimal, MessageValue::FLAGS),
            ));
        }
    }

    /**
     * whether the text is a decimal: digits,
     * with an optional minus before them and optional digits after a dot
     */
    public static function isDecimal(string $text): bool
    {
        return preg_match(self::DECIMAL, $text) === 1;
    }

    /**
     * the number as the decimal it was made of
     */
    public function text(): string
    {
        return $this->decimal;
    }

    /**
     * the number of the digits after the dot
     */
    public function scale(): int
    {
        $dot = strpos($this->decimal, '.');

        return $dot === false ? 0 : strlen($this->decimal) - $dot - 1;
    }

    /**
     * the number with the decimals, the digits after the dot:
     * rounded by the mode when it has more of them,
     * padded with zeros when it has fewer.
     * a result of zero has no minus
     *
     * @throws \InvalidArgumentException when the number of decimals
     *         is negative
     */
    public function rounded(int $decimals, RoundingMode $mode): self
    {
        if ($decimals < 0) {
            throw new \InvalidArgumentException(sprintf(
                'the number of decimals %s is negative.',
                json_encode($decimals, MessageValue::FLAGS),
            ));
        }

        $isNegative = str_starts_with($this->decimal, '-');
        $magnitude = ltrim($this->decimal, '-');
        $dot = strpos($magnitude, '.');
        $integer = $dot === false ? $magnitude : substr($magnitude, 0, $dot);
        $fraction = $dot === false ? '' : substr($magnitude, $dot + 1);
        $digits = $integer . str_pad(
            substr($fraction, 0, $decimals),
            $decimals,
            '0',
        );
        $rest = substr($fraction, $decimals);

        if (self::roundsUp($digits, $rest, $mode)) {
            $digits = self::incremented($digits);
        }

        $integerLength = strlen($digits) - $decimals;
        $integer = ltrim(substr($digits, 0, $integerLength), '0');
        $integer = $integer === '' ? '0' : $integer;
        $decimal = $decimals === 0
            ? $integer
            : $integer . '.' . substr($digits, $integerLength);
        $isZero = trim($decimal, '0.') === '';

        return new self($isNegative && !$isZero ? '-' . $decimal : $decimal);
    }

    /**
     * whether the magnitude rounds up, away from zero,
     * when the digits are kept and the rest is dropped
     */
    private static function roundsUp(
        string $digits,
        string $rest,
        RoundingMode $mode,
    ): bool {
        if ($rest === '' || $rest[0] < '5') {
            return false;
        }

        if ($rest[0] > '5' || trim(substr($rest, 1), '0') !== '') {
            return true;
        }

        $isLastDigitOdd = ((int) substr($digits, -1)) % 2 === 1;

        return match ($mode) {
            RoundingMode::HalfAwayFromZero => true,
            RoundingMode::HalfTowardsZero => false,
            RoundingMode::HalfEven => $isLastDigitOdd,
            RoundingMode::HalfOdd => !$isLastDigitOdd,
        };
    }

    /**
     * the digits plus one in the last place,
     * one digit longer when every digit was a nine
     */
    private static function incremented(string $digits): string
    {
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            if ($digits[$i] !== '9') {
                return substr($digits, 0, $i)
                    . (string) ((int) $digits[$i] + 1)
                    . str_repeat('0', strlen($digits) - $i - 1);
            }
        }

        return '1' . str_repeat('0', strlen($digits));
    }
}
