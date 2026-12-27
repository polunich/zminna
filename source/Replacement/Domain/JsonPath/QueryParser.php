<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

use Polunich\Zminna\Shared\Domain\Utf8;

/**
 * reads a JSONPath query by the grammar of RFC 9535
 * as far as a `Query` holds it: the root identifier,
 * then child and descendant segments in dot notation or in brackets,
 * with name, wildcard and index selectors,
 * and blank space where the grammar allows it
 *
 * @internal
 */
final class QueryParser
{
    /**
     * the characters of blank space (RFC 9535, 2.1.1)
     */
    private const BLANK = " \t\n\r";

    /**
     * the name of a member in dot notation (RFC 9535, 2.5.1.1).
     * the grammar leaves surrogates out and the ranges here do not,
     * as a query of valid UTF-8 holds none
     */
    private const MEMBER_NAME_SHORTHAND
        = '/\G[A-Za-z_\x{80}-\x{10FFFF}][A-Za-z0-9_\x{80}-\x{10FFFF}]*/u';

    /**
     * an index (RFC 9535, 2.3.3.1): no leading zero and no `-0`
     */
    private const INDEX = '/\G(?:0|-?[1-9][0-9]*)/';

    /**
     * the greatest magnitude of an index,
     * the range of the exact integers of I-JSON
     * that RFC 9535 requires (2.1)
     */
    private const MAX_INDEX = 9007199254740991;

    /**
     * what an escape of a string literal stands for,
     * by the character after its backslash (RFC 9535, 2.3.1.2).
     * the quote that encloses the literal and `u` are not among them
     */
    private const ESCAPES = [
        'b' => "\x08",
        'f' => "\x0C",
        'n' => "\x0A",
        'r' => "\x0D",
        't' => "\x09",
        '/' => '/',
        '\\' => '\\',
    ];

    private int $offset = 0;

    private function __construct(private readonly string $query) {}

    /**
     * the query that the text writes,
     * or null for a text that is not well-formed
     * or that holds a selector other than a name, an index and a wildcard
     */
    public static function parse(string $query): ?Query
    {
        if (!Utf8::isValid($query)) {
            return null;
        }

        return (new self($query))->query();
    }

    private function query(): ?Query
    {
        if (!$this->consume('$')) {
            return null;
        }

        $segments = [];

        while (true) {
            $blankLength = $this->skipBlank();

            if ($this->offset === strlen($this->query)) {
                return $blankLength === 0 ? new Query($segments) : null;
            }

            $segment = $this->segment();

            if ($segment === null) {
                return null;
            }

            $segments[] = $segment;
        }
    }

    private function segment(): ?Segment
    {
        if ($this->consume('..')) {
            $selectors = $this->consume('[')
                ? $this->bracketedSelection()
                : $this->shorthand();

            return $selectors === null ? null : Segment::descendant($selectors);
        }

        $selectors = match (true) {
            $this->consume('[') => $this->bracketedSelection(),
            $this->consume('.') => $this->shorthand(),
            default => null,
        };

        return $selectors === null ? null : Segment::child($selectors);
    }

    /**
     * the selector of a segment in dot notation, after its dots
     *
     * @return non-empty-list<Selector>|null
     */
    private function shorthand(): ?array
    {
        if ($this->consume('*')) {
            return [new WildcardSelector()];
        }

        $name = $this->matched(self::MEMBER_NAME_SHORTHAND);

        return $name === null ? null : [new NameSelector($name)];
    }

    /**
     * the selectors between the brackets of a segment, after the `[`
     *
     * @return non-empty-list<Selector>|null
     */
    private function bracketedSelection(): ?array
    {
        $selectors = [];

        do {
            $this->skipBlank();
            $selector = $this->selector();

            if ($selector === null) {
                return null;
            }

            $selectors[] = $selector;
            $this->skipBlank();
        } while ($this->consume(','));

        return $this->consume(']') ? $selectors : null;
    }

    private function selector(): ?Selector
    {
        if ($this->consume('*')) {
            return new WildcardSelector();
        }

        $quote = $this->query[$this->offset] ?? '';

        if ($quote === '"' || $quote === "'") {
            $this->offset++;
            $name = $this->stringLiteral($quote);

            return $name === null ? null : new NameSelector($name);
        }

        $index = $this->matched(self::INDEX);

        if ($index === null) {
            return null;
        }

        $value = (int) $index;

        // the cast gives the greatest or the least integer of PHP
        // for an index beyond it
        return (string) $value === $index && abs($value) <= self::MAX_INDEX
            ? new IndexSelector($value)
            : null;
    }

    /**
     * the name that a string literal writes, after its opening quote,
     * up to the same quote (RFC 9535, 2.3.1):
     * a control character stands only as an escape,
     * and the other quote may stand as it is
     */
    private function stringLiteral(string $quote): ?string
    {
        $name = '';
        $length = strlen($this->query);

        while ($this->offset < $length) {
            $character = $this->query[$this->offset];
            $this->offset++;

            if ($character === $quote) {
                return $name;
            }

            if (ord($character) < 0x20) {
                return null;
            }

            if ($character !== '\\') {
                $name .= $character;

                continue;
            }

            $escaped = $this->escaped($quote);

            if ($escaped === null) {
                return null;
            }

            $name .= $escaped;
        }

        return null;
    }

    /**
     * what the escape after a backslash stands for in a literal of the quote,
     * or null for an escape that the grammar does not allow
     */
    private function escaped(string $quote): ?string
    {
        $letter = $this->query[$this->offset] ?? '';
        $this->offset++;

        if ($letter === $quote) {
            return $quote;
        }

        if ($letter !== 'u') {
            return self::ESCAPES[$letter] ?? null;
        }

        $codePoint = $this->hexadecimal();

        if ($codePoint === null || self::isLowSurrogate($codePoint)) {
            return null;
        }

        if ($codePoint < 0xD800 || $codePoint > 0xDBFF) {
            return Utf8::character($codePoint);
        }

        $low = $this->consume('\u') ? $this->hexadecimal() : null;

        if ($low === null || !self::isLowSurrogate($low)) {
            return null;
        }

        return Utf8::character(
            0x10000 + (($codePoint - 0xD800) << 10) + ($low - 0xDC00),
        );
    }

    private static function isLowSurrogate(int $codeUnit): bool
    {
        return $codeUnit >= 0xDC00 && $codeUnit <= 0xDFFF;
    }

    /**
     * the code unit of the four hexadecimal digits at the offset,
     * in either case
     */
    private function hexadecimal(): ?int
    {
        $digits = $this->matched('/\G[0-9A-Fa-f]{4}/');

        return $digits === null ? null : (int) hexdec($digits);
    }

    /**
     * moves past the text when the query holds it at the offset
     */
    private function consume(string $text): bool
    {
        $length = strlen($text);

        if (substr_compare($this->query, $text, $this->offset, $length) !== 0) {
            return false;
        }

        $this->offset += $length;

        return true;
    }

    /**
     * moves past the blank space at the offset and gives its length
     */
    private function skipBlank(): int
    {
        $length = strspn($this->query, self::BLANK, $this->offset);
        $this->offset += $length;

        return $length;
    }

    /**
     * moves past what the pattern matches at the offset and gives it
     */
    private function matched(string $pattern): ?string
    {
        $matches = preg_match(
            $pattern,
            $this->query,
            $match,
            0,
            $this->offset,
        );

        if ($matches !== 1) {
            return null;
        }

        $this->offset += strlen($match[0]);

        return $match[0];
    }
}
