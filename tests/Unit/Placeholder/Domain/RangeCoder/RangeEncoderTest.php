<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain\RangeCoder;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\FrequencyTable;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeBounds;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeDecoder;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeEncoder;

/**
 * the encoder with the decoder that reads its digits:
 * neither has a meaning without the other
 */
final class RangeEncoderTest extends TestCase
{
    private const BASE = 60;

    /**
     * @return iterable<string, array{array<array-key, int>, list<string>}>
     */
    public static function messages(): iterable
    {
        $frequencies = ['a' => 1, 'b' => 60, 'c' => 3];

        yield 'no symbol' => [$frequencies, []];
        yield 'the first symbol alone' => [$frequencies, ['a']];
        yield 'the last symbol alone' => [$frequencies, ['c']];
        yield 'every symbol' => [$frequencies, ['c', 'a', 'b', 'b', 'c', 'a']];
        yield 'a hundred of the likeliest' => [
            $frequencies,
            array_fill(0, 100, 'b'),
        ];
        yield 'a hundred of the last' => [
            $frequencies,
            array_fill(0, 100, 'c'),
        ];
        yield 'a hundred of the unlikeliest' => [
            $frequencies,
            array_fill(0, 100, 'a'),
        ];
        yield 'the only symbol there is' => [['a' => 5], ['a', 'a', 'a']];
        yield 'digits as symbols' => [
            array_fill_keys(range(0, 9), 1),
            str_split('9081726354'),
        ];
    }

    /**
     * @param array<array-key, int> $frequencies
     * @param list<string> $symbols
     */
    #[Test]
    #[DataProvider('messages')]
    public function writesSymbolsThatTheDecoderReads(
        array $frequencies,
        array $symbols,
    ): void {
        self::assertSame($symbols, self::read(
            self::written(self::table($frequencies), $symbols),
            self::table($frequencies),
            count($symbols),
        ));
    }

    /**
     * the base of the digits,
     * the most symbols of a table and the greatest frequency of each,
     * whose product the narrowest range of the base holds
     *
     * @return iterable<string, array{int, int, int}>
     */
    public static function basesWithTables(): iterable
    {
        yield 'the least base, with every place of its range' => [2, 4, 4];
        yield 'the base of a placeholder' => [self::BASE, 70, 40];
        yield 'the greatest base' => [63, 70, 40];
    }

    /**
     * random frequencies and messages of a fixed seed reach a carry
     * over one digit and over several
     */
    #[Test]
    #[DataProvider('basesWithTables')]
    public function writesRandomSymbolsThatTheDecoderReads(
        int $base,
        int $maxSymbolCount,
        int $maxFrequency,
    ): void {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(7));

        for ($i = 0; $i < 2_000; $i++) {
            $frequencies = [];

            for ($j = $random->getInt(1, $maxSymbolCount); $j > 0; $j--) {
                $frequencies[] = $random->getInt(1, $maxFrequency);
            }

            $symbols = [];

            for ($j = $random->getInt(1, 60); $j > 0; $j--) {
                $symbols[] = (string) $random->getInt(
                    0,
                    count($frequencies) - 1,
                );
            }

            $table = self::table($frequencies, $base);

            self::assertSame($symbols, self::read(
                self::written($table, $symbols, $base),
                $table,
                count($symbols),
                $base,
            ));
        }
    }

    #[Test]
    public function writesDigitsBelowTheBase(): void
    {
        $table = self::table(['a' => 7, 'b' => 11, 'c' => 13]);
        $digits = self::written($table, str_split(str_repeat('cbacb', 40)));

        self::assertNotSame([], $digits);

        foreach ($digits as $digit) {
            self::assertGreaterThanOrEqual(0, $digit);
            self::assertLessThan(self::BASE, $digit);
        }
    }

    /**
     * a likely symbol takes a part of a digit:
     * a thousand with a share of 63 in 64 take four digits
     */
    #[Test]
    public function writesFewerDigitsForLikelierSymbols(): void
    {
        $table = self::table(['a' => 63, 'b' => 1]);

        self::assertLessThanOrEqual(
            5,
            count(self::written($table, [...array_fill(0, 1_000, 'a'), 'b'])),
        );
        self::assertGreaterThan(
            1_000,
            count(self::written($table, array_fill(0, 1_000, 'b'))),
        );
    }

    #[Test]
    public function writesNoZerosAtTheEnd(): void
    {
        $table = self::table(['a' => 1, 'b' => 1]);

        self::assertSame(
            [],
            self::written($table, array_fill(0, 50, 'a')),
        );
    }

    #[Test]
    public function readsTheSymbolsAlsoWithZerosAfterTheDigits(): void
    {
        $table = self::table(['a' => 3, 'b' => 4, 'c' => 5]);
        $symbols = ['c', 'b', 'a', 'a'];
        $digits = self::written($table, $symbols);

        self::assertSame(
            $symbols,
            self::read([...$digits, 0, 0, 0], $table, 4),
        );
    }

    #[Test]
    public function readsTheSymbolsUpToTheOneThatEndsThem(): void
    {
        $table = self::table(['.' => 1, 'a' => 2, 'b' => 2]);
        $decoder = new RangeDecoder(
            self::written($table, ['a', 'b', '.', '.', 'b']),
            new RangeBounds(self::BASE),
        );

        self::assertSame('ab', $decoder->decodeUntil('.', $table));
        self::assertSame('', $decoder->decodeUntil('.', $table));
        self::assertSame('b', $decoder->decode($table));
    }

    /**
     * the width of a range seldom divides by the sum of the frequencies
     */
    #[Test]
    public function readsTheLastSymbolInWhatTheDivisionLeaves(): void
    {
        $table = self::table(['a' => 3, 'b' => 4]);

        self::assertSame(
            ['b'],
            self::read(array_fill(0, 5, self::BASE - 1), $table, 1),
        );
    }

    /**
     * without the refusal the range would get no width,
     * and the encoder would write digits forever
     */
    #[Test]
    public function refusesASymbolThatTheTableDoesNotHold(): void
    {
        $encoder = new RangeEncoder(new RangeBounds(self::BASE));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'the symbol ":" has no frequency among the symbols "ab".',
        );

        $encoder->encode(self::table(['a' => 8, 'b' => 8]), 'a', ':');
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function symbolsOfTwoTables(): iterable
    {
        yield 'symbols that the first table makes likely' => [
            array_fill(0, 40, 'x'),
            'first',
        ];
        yield 'symbols that the second table makes likely' => [
            array_fill(0, 40, 'y'),
            'second',
        ];
        yield 'symbols that leave the first table the wider range' => [
            ['x', 'y'],
            'first',
        ];
        yield 'a symbol that the second table alone holds' => [
            ['x', 'z'],
            'second',
        ];
        yield 'no symbol' => [[], 'first'];
    }

    /**
     * @param list<string> $symbols
     */
    #[Test]
    #[DataProvider('symbolsOfTwoTables')]
    public function writesSymbolsWithTheTableThatTakesTheFewestDigits(
        array $symbols,
        string $name,
    ): void {
        $names = self::table(['first' => 1, 'second' => 1]);
        $tablesByName = [
            'first' => self::table(['x' => 59, 'y' => 1]),
            'second' => self::table(['x' => 1, 'y' => 59, 'z' => 1]),
        ];
        $encoder = new RangeEncoder(new RangeBounds(self::BASE));
        $encoder->encode($names, 'second');

        $encoder->encodeWithShortest($names, $tablesByName, ...$symbols);

        $decoder = new RangeDecoder(
            $encoder->finalize(),
            new RangeBounds(self::BASE),
        );
        self::assertSame('second', $decoder->decode($names));
        self::assertSame($name, $decoder->decode($names));
        self::assertSame($symbols, array_map(
            static fn(): string => $decoder->decode($tablesByName[$name]),
            $symbols,
        ));
    }

    #[Test]
    public function refusesASymbolThatNoneOfTheTablesHold(): void
    {
        $names = self::table(['first' => 1, 'second' => 1]);
        $encoder = new RangeEncoder(new RangeBounds(self::BASE));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'the symbol "z" has no frequency among the symbols "x".',
        );

        $encoder->encodeWithShortest(
            $names,
            [
                'first' => self::table(['x' => 1]),
                'second' => self::table(['y' => 1]),
            ],
            'z',
        );
    }

    /**
     * @param array<array-key, int> $frequencies
     */
    private static function table(
        array $frequencies,
        int $base = self::BASE,
    ): FrequencyTable {
        return new FrequencyTable($frequencies, new RangeBounds($base));
    }

    /**
     * @param list<string> $symbols
     *
     * @return list<int>
     */
    private static function written(
        FrequencyTable $table,
        array $symbols,
        int $base = self::BASE,
    ): array {
        $encoder = new RangeEncoder(new RangeBounds($base));
        $encoder->encode($table, ...$symbols);

        return $encoder->finalize();
    }

    /**
     * @param list<int> $digits
     *
     * @return list<string>
     */
    private static function read(
        array $digits,
        FrequencyTable $table,
        int $symbolCount,
        int $base = self::BASE,
    ): array {
        $decoder = new RangeDecoder($digits, new RangeBounds($base));
        $symbols = [];

        for ($i = 0; $i < $symbolCount; $i++) {
            $symbols[] = $decoder->decode($table);
        }

        return $symbols;
    }
}
