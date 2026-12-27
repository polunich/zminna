<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Formatting;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Source\Domain\Formatting\Decimal;
use Polunich\Zminna\Source\Domain\Formatting\RoundingMode;

final class DecimalTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function decimals(): iterable
    {
        yield 'zero' => ['0', 0];
        yield 'integer' => ['1234', 0];
        yield 'negative with digits after the dot' => ['-1234.50', 2];
        yield 'leading zeros' => ['007', 0];
        yield 'zero after the dot' => ['1.0', 1];
        yield 'more digits than a float holds' => [
            '12345678901234567890.125',
            3,
        ];
    }

    #[Test]
    #[DataProvider('decimals')]
    public function holdsADecimalAndItsScale(string $decimal, int $scale): void
    {
        $number = new Decimal($decimal);

        self::assertTrue(Decimal::isDecimal($decimal));
        self::assertSame($decimal, $number->text());
        self::assertSame($scale, $number->scale());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nonDecimals(): iterable
    {
        yield 'empty' => [''];
        yield 'minus alone' => ['-'];
        yield 'dot at the end' => ['1.'];
        yield 'dot at the start' => ['.5'];
        yield 'plus' => ['+1'];
        yield 'exponent' => ['1e3'];
        yield 'comma' => ['1,5'];
        yield 'space' => [' 1'];
        yield 'line feed at the end' => ["1\n"];
        yield 'two minus signs' => ['--1'];
        yield 'digit outside ASCII' => ["\u{0661}"];
    }

    #[Test]
    #[DataProvider('nonDecimals')]
    public function refusesTextThatIsNoDecimal(string $text): void
    {
        self::assertFalse(Decimal::isDecimal($text));
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            json_encode($text, MessageValue::FLAGS)
                . ' is not a decimal, such as "-1234.50".',
        );

        new Decimal($text);
    }

    /**
     * @return iterable<string, array{string, int, RoundingMode, string}>
     */
    public static function roundingModes(): iterable
    {
        yield 'half away from zero' => ['2.345', 2, RoundingMode::HalfAwayFromZero, '2.35'];
        yield 'half toward zero' => ['2.345', 2, RoundingMode::HalfTowardsZero, '2.34'];
        yield 'half toward zero to an odd digit' => [
            '2.355',
            2,
            RoundingMode::HalfTowardsZero,
            '2.35',
        ];
        yield 'half to an even digit below' => [
            '2.345',
            2,
            RoundingMode::HalfEven,
            '2.34',
        ];
        yield 'half to an even digit above' => [
            '2.355',
            2,
            RoundingMode::HalfEven,
            '2.36',
        ];
        yield 'half to an odd digit above' => [
            '2.345',
            2,
            RoundingMode::HalfOdd,
            '2.35',
        ];
        yield 'half to an odd digit below' => [
            '2.355',
            2,
            RoundingMode::HalfOdd,
            '2.35',
        ];
        yield 'more than half toward zero' => [
            '2.3451',
            2,
            RoundingMode::HalfTowardsZero,
            '2.35',
        ];
        yield 'more than half in one digit toward zero' => ['2.6', 0, RoundingMode::HalfTowardsZero, '3'];
        yield 'more than half after an even digit' => ['2.6', 0, RoundingMode::HalfEven, '3'];
        yield 'more than half after an odd digit' => ['1.7', 0, RoundingMode::HalfOdd, '2'];
        yield 'half with zeros after it' => ['2.50', 0, RoundingMode::HalfEven, '2'];
        yield 'less than half away from zero' => [
            '2.344',
            2,
            RoundingMode::HalfAwayFromZero,
            '2.34',
        ];
        yield 'negative half away from zero' => [
            '-2.345',
            2,
            RoundingMode::HalfAwayFromZero,
            '-2.35',
        ];
        yield 'negative to zero' => ['-0.004', 2, RoundingMode::HalfAwayFromZero, '0.00'];
        yield 'carry into a new digit' => [
            '99.99',
            1,
            RoundingMode::HalfAwayFromZero,
            '100.0',
        ];
        yield 'carry across the dot' => ['9.995', 2, RoundingMode::HalfAwayFromZero, '10.00'];
        yield 'odd integer to an even one' => [
            '1.5',
            0,
            RoundingMode::HalfEven,
            '2',
        ];
        yield 'even integer kept' => ['2.5', 0, RoundingMode::HalfEven, '2'];
        yield 'half below one toward zero' => ['0.5', 0, RoundingMode::HalfTowardsZero, '0'];
        yield 'negative half to an integer' => [
            '-0.5',
            0,
            RoundingMode::HalfAwayFromZero,
            '-1',
        ];
        yield 'zeros added' => ['5', 2, RoundingMode::HalfAwayFromZero, '5.00'];
        yield 'leading zeros dropped' => ['007.5', 0, RoundingMode::HalfAwayFromZero, '8'];
        yield 'more digits than a float holds' => [
            '12345678901234567890.125',
            2,
            RoundingMode::HalfEven,
            '12345678901234567890.12',
        ];
    }

    #[Test]
    #[DataProvider('roundingModes')]
    public function roundsOnItsDigits(
        string $decimal,
        int $decimals,
        RoundingMode $mode,
        string $rounded,
    ): void {
        self::assertSame(
            $rounded,
            (new Decimal($decimal))->rounded($decimals, $mode)->text(),
        );
    }

    #[Test]
    public function refusesANegativeNumberOfDecimals(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the number of decimals -1 is negative.');

        (new Decimal('1.5'))->rounded(-1, RoundingMode::HalfAwayFromZero);
    }
}
