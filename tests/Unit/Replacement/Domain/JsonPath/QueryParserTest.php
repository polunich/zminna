<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\IndexSelector;
use Polunich\Zminna\Replacement\Domain\JsonPath\NameSelector;
use Polunich\Zminna\Replacement\Domain\JsonPath\Query;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryParser;
use Polunich\Zminna\Replacement\Domain\JsonPath\Segment;
use Polunich\Zminna\Replacement\Domain\JsonPath\Selector;
use Polunich\Zminna\Replacement\Domain\JsonPath\WildcardSelector;

final class QueryParserTest extends TestCase
{
    /**
     * the queries of child segments with names, indices and wildcards,
     * each with the selectors of its segments
     *
     * @return iterable<string, array{string, list<non-empty-list<Selector>>}>
     */
    public static function queriesOfChildSegments(): iterable
    {
        yield 'root alone' => ['$', []];
        yield 'name in dot notation' => ['$.title', [[self::byName('title')]]];
        yield 'names in dot notation' => [
            '$.content.rendered',
            [[self::byName('content')], [self::byName('rendered')]],
        ];
        yield 'name with an underscore and digits' => [
            '$._a1',
            [[self::byName('_a1')]],
        ];
        yield 'name with letters beyond ASCII' => [
            "\$.\u{E9}t\u{E9}",
            [[self::byName("\u{E9}t\u{E9}")]],
        ];
        yield 'wildcard in dot notation' => ['$.*', [[self::wildcard()]]];
        yield 'wildcard in brackets' => ['$[*]', [[self::wildcard()]]];
        yield 'name between apostrophes' => [
            "\$['my-key']",
            [[self::byName('my-key')]],
        ];
        yield 'name between quotes' => ['$["a b"]', [[self::byName('a b')]]];
        yield 'empty name' => ["\$['']", [[self::byName('')]]];
        yield 'index' => ['$[0]', [[self::byIndex(0)]]];
        yield 'negative index' => ['$[-1]', [[self::byIndex(-1)]]];
        yield 'greatest index' => [
            '$[9007199254740991]',
            [[self::byIndex(9007199254740991)]],
        ];
        yield 'least index' => [
            '$[-9007199254740991]',
            [[self::byIndex(-9007199254740991)]],
        ];
        yield 'several selectors' => [
            "\$['a', 0,*]",
            [[self::byName('a'), self::byIndex(0), self::wildcard()]],
        ];
        yield 'blank space where the grammar allows it' => [
            "\$ \t.a\n[ 'b' ,\r1 ]",
            [[self::byName('a')], [self::byName('b'), self::byIndex(1)]],
        ];
        yield 'quote between apostrophes' => [
            "\$['\"']",
            [[self::byName('"')]],
        ];
        yield 'apostrophe between quotes' => [
            "\$[\"'\"]",
            [[self::byName("'")]],
        ];
        yield 'escaped apostrophe' => ["\$['\\'']", [[self::byName("'")]]];
        yield 'escaped quote' => ['$["\""]', [[self::byName('"')]]];
        yield 'escapes of letters' => [
            "\$['\\b\\f\\n\\r\\t\\/\\\\']",
            [[self::byName("\x08\x0C\n\r\t/\\")]],
        ];
        yield 'escape of a code point' => [
            "\$['\\u00e9\\u00C9']",
            [[self::byName("\u{E9}\u{C9}")]],
        ];
        yield 'escapes of the last character of one byte and the next' => [
            "\$['\\u0061\\u007F\\u0080']",
            [[self::byName("a\x7F\u{80}")]],
        ];
        yield 'escapes of the last character of two bytes and the next' => [
            "\$['\\u07FF\\u0800']",
            [[self::byName("\u{7FF}\u{800}")]],
        ];
        yield 'escapes of the characters around the surrogates' => [
            "\$['\\uD7FF\\uE000']",
            [[self::byName("\u{D7FF}\u{E000}")]],
        ];
        yield 'escapes of the first and the last surrogate pair' => [
            "\$['\\uD800\\uDC00\\uDBFF\\uDFFF']",
            [[self::byName("\u{10000}\u{10FFFF}")]],
        ];
        yield 'escape of a surrogate pair' => [
            "\$['\\uD83D\\ude00']",
            [[self::byName("\u{1F600}")]],
        ];
        yield 'escape of the last code point of the basic plane' => [
            "\$['\\uFFFF']",
            [[self::byName("\u{FFFF}")]],
        ];
    }

    /**
     * @param list<non-empty-list<Selector>> $selectors
     */
    #[Test]
    #[DataProvider('queriesOfChildSegments')]
    public function readsTheChildSegmentsOfAQuery(
        string $query,
        array $selectors,
    ): void {
        self::assertEquals(
            new Query(array_map(Segment::child(...), $selectors)),
            QueryParser::parse($query),
        );
    }

    /**
     * @return iterable<string, array{string, list<Segment>}>
     */
    public static function queriesWithDescendantSegments(): iterable
    {
        yield 'name' => ['$..a', [Segment::descendant([self::byName('a')])]];
        yield 'wildcard' => ['$..*', [Segment::descendant([self::wildcard()])]];
        yield 'selectors in brackets' => [
            "\$..['a', 0]",
            [Segment::descendant([self::byName('a'), self::byIndex(0)])],
        ];
        yield 'between child segments' => [
            '$.a..b.c',
            [
                Segment::child([self::byName('a')]),
                Segment::descendant([self::byName('b')]),
                Segment::child([self::byName('c')]),
            ],
        ];
    }

    /**
     * @param list<Segment> $segments
     */
    #[Test]
    #[DataProvider('queriesWithDescendantSegments')]
    public function readsTheDescendantSegmentsOfAQuery(
        string $query,
        array $segments,
    ): void {
        self::assertEquals(new Query($segments), QueryParser::parse($query));
    }

    /**
     * the queries that are not well-formed,
     * and those that hold a selector other than a name,
     * an index and a wildcard
     *
     * @return iterable<string, array{string}>
     */
    public static function wrongQueries(): iterable
    {
        yield 'empty' => [''];
        yield 'no root' => ['title'];
        yield 'blank space before the root' => [' $.a'];
        yield 'blank space after the last segment' => ['$.a '];
        yield 'two roots' => ['$$'];
        yield 'dot alone' => ['$.'];
        yield 'dot at the end' => ['$.a.'];
        yield 'two dots alone' => ['$..'];
        yield 'three dots' => ['$...a'];
        yield 'blank space between two dots' => ['$. .a'];
        yield 'blank space after two dots' => ['$.. a'];
        yield 'empty brackets after two dots' => ['$..[]'];
        yield 'name in dot notation that starts with a digit' => ['$.1a'];
        yield 'name in dot notation with a dash' => ['$.my-key'];
        yield 'text after a segment' => ["\$['a']x"];
        yield 'empty brackets' => ['$[]'];
        yield 'brackets left open' => ["\$['a'"];
        yield 'leading comma' => ['$[,1]'];
        yield 'trailing comma' => ['$[1,]'];
        yield 'slice' => ['$[1:2]'];
        yield 'filter' => ['$[?@.a]'];
        yield 'leading zero' => ['$[01]'];
        yield 'negative zero' => ['$[-0]'];
        yield 'index beyond the range of I-JSON' => ['$[9007199254740992]'];
        yield 'negative index beyond the range of I-JSON' => [
            '$[-9007199254740992]',
        ];
        yield 'index of many digits' => ['$[12345678901234567890]'];
        yield 'literal left open' => ["\$['a]"];
        yield 'control character in a literal' => ["\$['a\nb']"];
        yield 'escaped apostrophe between quotes' => ["\$[\"\\'\"]"];
        yield 'escaped quote between apostrophes' => ["\$['\\\"']"];
        yield 'unknown escape' => ["\$['\\x']"];
        yield 'escape with a capital U' => ["\$['\\U0041']"];
        yield 'escape with three digits' => ["\$['\\u041']"];
        yield 'backslash at the end' => ["\$['\\"];
        yield 'high surrogate alone' => ["\$['\\uD83D']"];
        yield 'high surrogate before a character' => ["\$['\\uD83Da']"];
        yield 'high surrogate before another escape' => [
            "\$['\\uD83D\\u0041']",
        ];
        yield 'high surrogate before a character past the low ones' => [
            "\$['\\uD83D\\uE000']",
        ];
        yield 'last high surrogate alone' => ["\$['\\uDBFF']"];
        yield 'low surrogate alone' => ["\$['\\uDE00']"];
        yield 'first low surrogate alone' => ["\$['\\uDC00']"];
        yield 'last low surrogate alone' => ["\$['\\uDFFF']"];
        yield 'invalid UTF-8' => ["\$['\xFF']"];
    }

    #[Test]
    #[DataProvider('wrongQueries')]
    public function readsNoQueryFromATextOutsideItsGrammar(string $query): void
    {
        self::assertNull(QueryParser::parse($query));
    }

    private static function byName(string $name): NameSelector
    {
        return new NameSelector($name);
    }

    private static function byIndex(int $index): IndexSelector
    {
        return new IndexSelector($index);
    }

    private static function wildcard(): WildcardSelector
    {
        return new WildcardSelector();
    }
}
