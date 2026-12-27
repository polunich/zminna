<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\Replacer\Fallbacks;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

final class FallbacksTest extends TestCase
{
    private const OPENING_TAG = '((zminna source=a))';

    private const CLOSING_TAG = '((/zminna))';

    /**
     * nested fallbacks pair from the inside out,
     * and the pairs come in the order of their opening tags
     */
    #[Test]
    public function pairsEachClosingTagWithTheNearestOpenOpeningTag(): void
    {
        $text = self::OPENING_TAG . 'a' . self::OPENING_TAG . 'b' . self::CLOSING_TAG
            . self::CLOSING_TAG;

        self::assertSame(
            [[0, 3], [1, 2]],
            self::pairs($text, array_fill(0, 4, TextSink::inText(1, 0))),
        );
    }

    /**
     * @return iterable<string, array{TextSink, TextSink}>
     */
    public static function otherSinks(): iterable
    {
        yield 'another run of the element' => [
            TextSink::inText(1, 0),
            TextSink::inText(1, 1),
        ];
        yield 'another element' => [TextSink::inText(1, 0), TextSink::inText(2, 0)];
        yield 'an attribute of the element' => [
            TextSink::inText(1, 0),
            TextSink::inAttribute(1, 'title'),
        ];
        yield 'another attribute of the tag' => [
            TextSink::inAttribute(1, 'title'),
            TextSink::inAttribute(1, 'alt'),
        ];
        yield 'another comment' => [
            TextSink::inComment(1),
            TextSink::inComment(2),
        ];
    }

    #[Test]
    #[DataProvider('otherSinks')]
    public function pairsNoClosingTagWithAnOpeningTagOfAnotherSink(
        TextSink $openingTagSink,
        TextSink $closingTagSink,
    ): void {
        self::assertSame(
            [],
            self::pairs(self::OPENING_TAG . 'a' . self::CLOSING_TAG, [
                $openingTagSink,
                $closingTagSink,
            ]),
        );
    }

    /**
     * an opening and a closing tag of one text sink pair
     * whatever opening tags of other text sinks, or of none, stand between them
     */
    #[Test]
    public function passesOverTheOpeningTagsOfOtherSinks(): void
    {
        $text = self::OPENING_TAG . 'a' . self::OPENING_TAG . 'b' . self::OPENING_TAG . 'c'
            . self::CLOSING_TAG;
        $sink = TextSink::inText(1, 0);

        self::assertSame(
            [[0, 3]],
            self::pairs($text, [
                0 => $sink,
                1 => TextSink::inAttribute(2, 'title'),
                3 => $sink,
            ]),
        );
    }

    #[Test]
    public function pairsNoClosingTagBeforeEveryOpeningTag(): void
    {
        $text = self::CLOSING_TAG . self::OPENING_TAG . 'a' . self::CLOSING_TAG;

        self::assertSame(
            [[1, 2]],
            self::pairs($text, array_fill(0, 3, TextSink::inText(1, 0))),
        );
    }

    /**
     * @return iterable<string, array{string, list<array{int, int}>}>
     */
    public static function tagsThatCloseThemselves(): iterable
    {
        yield 'before a closing tag' => [
            '((zminna source=b /))a' . self::CLOSING_TAG,
            [],
        ];
        yield 'between an opening tag and its closing tag' => [
            self::OPENING_TAG . '((zminna source=b /))' . self::CLOSING_TAG,
            [[0, 2]],
        ];
    }

    /**
     * @param list<array{int, int}> $pairs
     */
    #[Test]
    #[DataProvider('tagsThatCloseThemselves')]
    public function pairsNoTagThatClosesItself(string $text, array $pairs): void
    {
        self::assertSame(
            $pairs,
            self::pairs($text, array_fill(0, 3, TextSink::inText(1, 0))),
        );
    }

    /**
     * @return iterable<string, array{TextSink, string, list<array{int, int}>}>
     */
    public static function quotesBetween(): iterable
    {
        yield 'a quote in the delimiter of a block' => [
            TextSink::inBlockDelimiter(1),
            'a"b',
            [],
        ];
        yield 'no quote in the delimiter of a block' => [
            TextSink::inBlockDelimiter(1),
            "a'b",
            [[0, 1]],
        ];
        yield 'a quote in a comment' => [
            TextSink::inComment(1),
            'a"b',
            [[0, 1]],
        ];
        yield 'a quote in a text' => [TextSink::inText(1, 0), 'a"b', [[0, 1]]];
        yield 'a quote in an attribute' => [
            TextSink::inAttribute(1, 'title'),
            'a"b',
            [[0, 1]],
        ];
        yield 'a quote in a plain text' => [
            TextSink::inPlainText(),
            'a"b',
            [[0, 1]],
        ];
    }

    /**
     * in the delimiter of a block, a `"` between an opening and a closing tag
     * ends a string of its JSON, and they do not match;
     * in any other text sink it is text
     *
     * @param list<array{int, int}> $pairs
     */
    #[Test]
    #[DataProvider('quotesBetween')]
    public function pairsNoFallbackAcrossAQuoteInTheDelimiterOfABlock(
        TextSink $sink,
        string $fallback,
        array $pairs,
    ): void {
        self::assertSame(
            $pairs,
            self::pairs(
                'x"' . self::OPENING_TAG . $fallback . self::CLOSING_TAG . '"y',
                [$sink, $sink],
            ),
        );
    }

    /**
     * @return iterable<string, array{string, list<array{int, int}>}>
     */
    public static function quotesInNestedFallbacks(): iterable
    {
        yield 'a quote before the inner fallback' => [
            self::OPENING_TAG . '"' . self::OPENING_TAG . self::CLOSING_TAG
                . self::CLOSING_TAG,
            [[1, 2]],
        ];
        yield 'a quote in the inner opening tag' => [
            self::OPENING_TAG . '((zminna source=a id="b"))' . self::CLOSING_TAG
                . self::CLOSING_TAG,
            [[1, 2]],
        ];
        yield 'a quote in the inner fallback' => [
            self::OPENING_TAG . self::OPENING_TAG . '"' . self::CLOSING_TAG
                . self::CLOSING_TAG,
            [],
        ];
        yield 'a quote after the inner fallback' => [
            self::OPENING_TAG . self::OPENING_TAG . self::CLOSING_TAG . '"'
                . self::CLOSING_TAG,
            [[1, 2]],
        ];
        yield 'a quote between two fallbacks' => [
            self::OPENING_TAG . self::CLOSING_TAG . '"' . self::OPENING_TAG
                . self::CLOSING_TAG,
            [[0, 1], [2, 3]],
        ];
    }

    /**
     * a `"` in the delimiter of a block parts the tags before it
     * from those after it, and leaves the fallbacks on either side
     *
     * @param list<array{int, int}> $pairs
     */
    #[Test]
    #[DataProvider('quotesInNestedFallbacks')]
    public function pairsTheNestedFallbacksThatHoldNoQuote(
        string $text,
        array $pairs,
    ): void {
        self::assertSame(
            $pairs,
            self::pairs(
                $text,
                array_fill(0, 4, TextSink::inBlockDelimiter(1)),
            ),
        );
    }

    #[Test]
    public function pairsTheTagsAroundANulByte(): void
    {
        self::assertSame(
            [[0, 1]],
            self::pairs(
                self::OPENING_TAG . "a\0b" . self::CLOSING_TAG,
                array_fill(0, 2, TextSink::inText(1, 0)),
            ),
        );
    }

    /**
     * @param array<int, TextSink> $sinks
     *
     * @return list<array{int, int}>
     */
    private static function pairs(string $text, array $sinks): array
    {
        $tokens = (new Scanner())->tokens($text);

        return Fallbacks::pairs(
            $text,
            $tokens->ends,
            $tokens->kinds,
            $sinks,
        );
    }
}
