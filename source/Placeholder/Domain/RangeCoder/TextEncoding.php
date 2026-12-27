<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain\RangeCoder;

use Polunich\Zminna\Shared\Domain\Utf8;

/**
 * writes a text without control characters of ASCII as symbols
 * and reads it back:
 * a character of ASCII is a symbol of its own,
 * and any other one is told by its code point.
 * most scripts take their letters from one or two windows of 128 code points,
 * so such a character takes its place in the window of the one before it,
 * and names its window only where that is another one.
 * an ideograph or a syllable of Hangul stands in one long range,
 * where the characters of a word share no window, and takes its place in it
 *
 * @internal
 */
final class TextEncoding
{
    /**
     * ends a text; it is no character
     */
    private const END = '';

    /**
     * in place of a character outside ASCII: its place in the window
     * of the one before it follows
     */
    private const SAME_WINDOW = 'same window';

    /**
     * in place of a character outside ASCII: its window
     * and its place there follow
     */
    private const OTHER_WINDOW = 'other window';

    /**
     * in place of an ideograph or a syllable of Hangul:
     * its place in their range follows
     */
    private const WIDE = 'wide';

    /**
     * the frequencies of the end of a text, of the characters of ASCII
     * but the small letters by their kinds,
     * and of the symbols that stand in place of the others,
     * in a table for each kind of texts, named for the characters
     * that most of the text is of.
     * each is a count for 1000 symbols, one at the least, over the titles
     * of random articles of Wikipedia in the languages of such texts:
     * 8 of the Latin script, 11 of other alphabets, and 3 of ideographs
     * and Hangul, each language with an equal share
     */
    private const FREQUENCIES = [
        'ASCII' => [
            'end' => 47,
            'space' => 85,
            'capital' => 4,
            'numeral' => 2,
            'other' => 1,
            self::SAME_WINDOW => 19,
            self::OTHER_WINDOW => 14,
            self::WIDE => 1,
        ],
        'window' => [
            'end' => 53,
            'space' => 75,
            'capital' => 1,
            'numeral' => 1,
            'other' => 1,
            self::SAME_WINDOW => 732,
            self::OTHER_WINDOW => 76,
            self::WIDE => 1,
        ],
        'wide' => [
            'end' => 119,
            'space' => 50,
            'capital' => 1,
            'numeral' => 3,
            'other' => 1,
            self::SAME_WINDOW => 122,
            self::OTHER_WINDOW => 26,
            self::WIDE => 565,
        ],
    ];

    /**
     * the frequencies of the small letters in a text of ASCII,
     * counted as those of the kinds are; in the other texts each is one.
     * a letter of ASCII is one byte of its tag, where any other character
     * is two or more, so a text of ASCII leaves its code the least room
     */
    private const LETTERS = [
        'a' => 81,
        'b' => 10,
        'c' => 22,
        'd' => 22,
        'e' => 73,
        'f' => 6,
        'g' => 12,
        'h' => 19,
        'i' => 62,
        'j' => 3,
        'k' => 15,
        'l' => 39,
        'm' => 20,
        'n' => 54,
        'o' => 51,
        'p' => 11,
        'q' => 1,
        'r' => 52,
        's' => 40,
        't' => 38,
        'u' => 27,
        'v' => 9,
        'w' => 6,
        'x' => 2,
        'y' => 12,
        'z' => 7,
    ];

    /**
     * the count of the code points of a window; ASCII is the first window
     */
    private const WINDOW_SIZE = 0x80;

    /**
     * the window before the first character outside ASCII:
     * the one after ASCII, which holds letters of the Latin script
     */
    private const FIRST_WINDOW = 1;

    /**
     * the count of the code points of Unicode
     */
    private const CODE_POINT_COUNT = 0x110000;

    /**
     * the first code point of the ideographs and that of the surrogates:
     * the syllables of Hangul stand between them as well
     */
    private const WIDE_START = 0x3400;

    private const WIDE_END = 0xD800;

    /**
     * the names of the tables of the symbols, each as likely as another
     */
    private readonly FrequencyTable $kinds;

    /** @var non-empty-array<string, FrequencyTable> */
    private readonly array $symbolsByKind;

    private readonly FrequencyTable $windowPlaces;

    /**
     * the first half of the number of a window and the second one.
     * the windows of the alphabets are among those whose first half is zero,
     * so that half is as frequent as all the others and takes 0.17 of a digit
     *
     * @var array{FrequencyTable, FrequencyTable}
     */
    private readonly array $windowHalves;

    /**
     * the first half of the place of a character in the wide range
     * and the second one
     *
     * @var array{FrequencyTable, FrequencyTable}
     */
    private readonly array $wideHalves;

    public function __construct(RangeBounds $bounds)
    {
        $this->kinds = new FrequencyTable(
            array_fill_keys(array_keys(self::FREQUENCIES), 1),
            $bounds,
        );
        $rareLetters = array_fill_keys(array_keys(self::LETTERS), 1);
        $this->symbolsByKind = [
            'ASCII' => self::symbols('ASCII', self::LETTERS, $bounds),
            'window' => self::symbols('window', $rareLetters, $bounds),
            'wide' => self::symbols('wide', $rareLetters, $bounds),
        ];
        $this->windowPlaces = self::numbers(self::WINDOW_SIZE, $bounds);
        $count = self::halfCount(
            intdiv(self::CODE_POINT_COUNT, self::WINDOW_SIZE),
        );
        $this->windowHalves = [
            new FrequencyTable(
                [$count - 1, ...array_fill(0, $count - 1, 1)],
                $bounds,
            ),
            self::numbers($count, $bounds),
        ];
        $count = self::halfCount(self::WIDE_END - self::WIDE_START);
        $this->wideHalves = [
            self::numbers($count, $bounds),
            self::numbers($count, $bounds),
        ];
    }

    /**
     * @return list<FrequencyTable>
     */
    public function tables(): array
    {
        return [
            $this->kinds,
            ...array_values($this->symbolsByKind),
            $this->windowPlaces,
            ...$this->windowHalves,
            ...$this->wideHalves,
        ];
    }

    /**
     * writes the symbols of the text with the table that suits them best,
     * and then the places that the symbols of other characters announce
     *
     * @param string $text in UTF-8
     *
     * @throws \DomainException for a control character of ASCII
     */
    public function encode(string $text, RangeEncoder $encoder): void
    {
        $symbols = [];
        $places = [];
        $window = self::FIRST_WINDOW;

        for ($offset = 0; $offset < strlen($text); $offset += $length) {
            $length = self::characterLength($text[$offset]);

            if ($length === 1) {
                $symbols[] = $text[$offset];

                continue;
            }

            $codePoint = self::codePoint(substr($text, $offset, $length));

            if ($codePoint >= self::WIDE_START && $codePoint < self::WIDE_END) {
                $symbols[] = self::WIDE;
                array_push($places, ...self::halves(
                    $codePoint - self::WIDE_START,
                    $this->wideHalves,
                ));

                continue;
            }

            $previousWindow = $window;
            $window = intdiv($codePoint, self::WINDOW_SIZE);

            if ($window === $previousWindow) {
                $symbols[] = self::SAME_WINDOW;
            } else {
                $symbols[] = self::OTHER_WINDOW;
                array_push(
                    $places,
                    ...self::halves($window, $this->windowHalves),
                );
            }

            $places[] = [
                $this->windowPlaces,
                (string) ($codePoint % self::WINDOW_SIZE),
            ];
        }

        $encoder->encodeWithShortest(
            $this->kinds,
            $this->symbolsByKind,
            ...$symbols,
            ...[self::END],
        );

        foreach ($places as [$table, $place]) {
            $encoder->encode($table, $place);
        }
    }

    public function decode(RangeDecoder $decoder): string
    {
        $table = $this->symbolsByKind[$decoder->decode($this->kinds)];
        $symbols = [];

        while (($symbol = $decoder->decode($table)) !== self::END) {
            $symbols[] = $symbol;
        }

        $text = '';
        $window = self::FIRST_WINDOW;

        foreach ($symbols as $symbol) {
            if ($symbol === self::OTHER_WINDOW) {
                $window = self::readHalves($this->windowHalves, $decoder);
            }

            $text .= match ($symbol) {
                self::SAME_WINDOW, self::OTHER_WINDOW => Utf8::character(
                    $window * self::WINDOW_SIZE
                        + (int) $decoder->decode($this->windowPlaces),
                ),
                self::WIDE => Utf8::character(
                    self::WIDE_START
                        + self::readHalves($this->wideHalves, $decoder),
                ),
                default => $symbol,
            };
        }

        return $text;
    }

    /**
     * a number as the quotient and the remainder
     * of its division by the count of the values of the second half,
     * each with its table
     *
     * @param array{FrequencyTable, FrequencyTable} $halves
     *
     * @return array{
     *     array{FrequencyTable, string},
     *     array{FrequencyTable, string},
     * }
     */
    private static function halves(int $number, array $halves): array
    {
        [$quotients, $remainders] = $halves;
        $count = count($remainders->slices);

        return [
            [$quotients, (string) intdiv($number, $count)],
            [$remainders, (string) ($number % $count)],
        ];
    }

    /**
     * @param array{FrequencyTable, FrequencyTable} $halves
     */
    private static function readHalves(
        array $halves,
        RangeDecoder $decoder,
    ): int {
        [$quotients, $remainders] = $halves;

        return (int) $decoder->decode($quotients) * count($remainders->slices)
            + (int) $decoder->decode($remainders);
    }

    /**
     * how many values each half needs,
     * so that two halves tell every number below the count
     */
    private static function halfCount(int $count): int
    {
        return (int) ceil(sqrt($count));
    }

    /**
     * the numbers below the count, each as likely as another
     */
    private static function numbers(
        int $count,
        RangeBounds $bounds,
    ): FrequencyTable {
        return new FrequencyTable(array_fill(0, $count, 1), $bounds);
    }

    /**
     * @param 'ASCII'|'window'|'wide' $kind a table of `FREQUENCIES`
     * @param array<string, int> $letters the frequencies of the small letters
     */
    private static function symbols(
        string $kind,
        array $letters,
        RangeBounds $bounds,
    ): FrequencyTable {
        $counts = self::FREQUENCIES[$kind];
        $frequencies = [self::END => $counts['end']];

        foreach (range(' ', '~') as $character) {
            $character = (string) $character;
            $frequencies[$character] = $letters[$character] ?? $counts[
                match (true) {
                    $character === ' ' => 'space',
                    $character >= 'A' && $character <= 'Z' => 'capital',
                    strspn($character, '0123456789') === 1 => 'numeral',
                    default => 'other',
                }
            ];
        }

        foreach (
            [self::SAME_WINDOW, self::OTHER_WINDOW, self::WIDE] as $symbol
        ) {
            $frequencies[$symbol] = $counts[$symbol];
        }

        return new FrequencyTable($frequencies, $bounds);
    }

    /**
     * the count of the bytes of the character of UTF-8
     * that starts with the byte
     */
    private static function characterLength(string $byte): int
    {
        return match (true) {
            $byte < "\x80" => 1,
            $byte < "\xE0" => 2,
            $byte < "\xF0" => 3,
            default => 4,
        };
    }

    /**
     * the code point of a character outside ASCII: the bits of its first byte
     * after those that tell its length, and six bits of each other byte
     */
    private static function codePoint(string $character): int
    {
        $length = strlen($character);
        $codePoint = ord($character[0]) & (0x7F >> $length);

        for ($i = 1; $i < $length; $i++) {
            $codePoint = $codePoint << 6 | ord($character[$i]) & 0x3F;
        }

        return $codePoint;
    }
}
