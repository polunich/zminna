<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Tag\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tag\Domain\Grammar;

final class GrammarTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function sources(): iterable
    {
        yield 'word' => ['pet', true];
        yield 'letters, digits, underscore, hyphen' => ['Pet_2-b', true];
        yield 'digits' => ['616', true];
        yield 'zero, x and a digit' => ['0x5', true];
        yield 'namespace and name' => ['petstore/pet', true];
        yield 'hyphens in both' => ['my-plugin/pet-photo', true];
        yield 'three parts' => ['a/b/c', false];
        yield 'empty namespace' => ['/pet', false];
        yield 'empty name' => ['petstore/', false];
        yield 'empty' => ['', false];
        yield 'dot' => ['a.b', false];
        yield 'space' => ['a b', false];
        yield 'trailing newline' => ["pet\n", false];
        yield 'letter outside ASCII' => [
            "\u{0446}\u{0456}\u{043D}\u{0430}",
            false,
        ];
        yield 'double hyphen' => ['a--b', false];
        yield 'Wordpress' => ['Wordpress', false];
    }

    #[Test]
    #[DataProvider('sources')]
    public function acceptsASourceByTheGrammar(
        string $text,
        bool $isAccepted,
    ): void {
        self::assertSame($isAccepted, (new Grammar())->acceptsSource($text));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function names(): iterable
    {
        yield 'word' => ['field', true];
        yield 'letters, digits and underscores' => ['post_2_title', true];
        yield 'one letter' => ['a', true];
        yield 'empty' => ['', false];
        yield 'leading digit' => ['2a', false];
        yield 'leading underscore' => ['_a', false];
        yield 'capital letter' => ['Field', false];
        yield 'capital letter inside' => ['fIeld', false];
        yield 'hyphen' => ['a-b', false];
        yield 'dot' => ['a.b', false];
        yield 'trailing newline' => ["a\n", false];
    }

    #[Test]
    #[DataProvider('names')]
    public function acceptsANameByTheGrammar(
        string $text,
        bool $isAccepted,
    ): void {
        self::assertSame(
            $isAccepted,
            (new Grammar())->acceptsArgumentName($text),
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function reservedNames(): iterable
    {
        yield 'source' => ['source', true];
        yield 'formatter' => ['format', true];
        yield 'argument of the formatter' => ['format_decimals', true];
        yield 'prefix of the formatter alone' => ['format_', true];
        yield 'name of an argument of a source' => ['id', false];
        yield 'name that starts as the formatter' => ['formats', false];
        yield 'name that holds the source' => ['data_source', false];
    }

    #[Test]
    #[DataProvider('reservedNames')]
    public function reservesTheNamesThatTheSourceNeverGets(
        string $name,
        bool $isReserved,
    ): void {
        self::assertSame($isReserved, (new Grammar())->reservesName($name));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function argumentNames(): iterable
    {
        yield 'name of an argument of a source' => ['id', true];
        yield 'reserved name' => ['format_decimals', false];
        yield 'name outside the grammar' => ['Id', false];
    }

    #[Test]
    #[DataProvider('argumentNames')]
    public function acceptsTheNameOfAnArgumentThatASourceGets(
        string $name,
        bool $isAccepted,
    ): void {
        self::assertSame(
            $isAccepted,
            (new Grammar())->acceptsSourceArgumentName($name),
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function values(): iterable
    {
        yield 'word' => ['quantity', true];
        yield 'words' => ['New York', true];
        yield 'letters outside ASCII' => ["\u{0446}\u{0456} \u{043D}", true];
        yield 'signs' => ['~!@#$%^&*()_+-=[]{}<>|\\/:;"\'`,.?', true];
        yield 'sequences that WordPress rewrites' => [
            'a--b 1x2 Wordpress',
            true,
        ];
        yield 'text like a reference' => ['&nothing; &#x; &lt &#60', true];
        yield 'empty' => ['', false];
        yield 'leading space' => [' a', false];
        yield 'trailing space' => ['a ', false];
        yield 'space alone' => [' ', false];
        yield 'two spaces in a row' => ['a  b', false];
        yield 'no-break space' => ["a\u{00A0}b", false];
        yield 'zero-width space' => ["a\u{200B}b", false];
        yield 'trailing newline' => ["a\n", false];
        yield 'tab' => ["a\tb", false];
        yield 'NUL byte' => ["a\0", false];
        yield 'control character outside ASCII' => ["a\u{0085}b", false];
        yield 'bytes that are not UTF-8' => ["a\xFF", false];
        yield 'reference by a name' => ['a&amp;b', false];
        yield 'reference by a number' => ['a&#8211;b', false];
    }

    #[Test]
    #[DataProvider('values')]
    public function acceptsAValueByTheGrammar(
        string $text,
        bool $isAccepted,
    ): void {
        self::assertSame($isAccepted, (new Grammar())->acceptsValue($text));
    }

    /**
     * the grammar refuses the sources in which `wptexturize` would write
     * a multiplication sign for the `x`, and accepts the others
     *
     * @return iterable<string, array{string, bool}>
     */
    public static function products(): iterable
    {
        yield 'digits x digits' => ['1234x5678', false];
        yield 'zero, x and a digit' => ['0x5', true];
        yield 'zeros at a start before x' => ['p-0x5', true];
        yield 'one and zero before x' => ['10x5', false];
        yield 'two zeros before x' => ['00x5', false];
        yield 'letter before the digits' => ['a1x2', true];
        yield 'capital letter before the digits' => ['A1x2', true];
        yield 'letter before two digits' => ['a12x5', true];
        yield 'letter between the digits and x' => ['1ax2', true];
        yield 'every digit on both sides of x' => [
            '1234567890x1234567890',
            false,
        ];
        yield 'underscore before the digits' => ['_1x2', true];
        yield 'hyphen before the digits' => ['a-1x2', false];
        yield 'letter after the digits' => ['1x2a', true];
        yield 'underscore after the digits' => ['1x2_', true];
        yield 'hyphen after the digits' => ['1x2-', false];
        yield 'x at the end' => ['1x', true];
        yield 'no digit after x' => ['1xa', true];
        yield 'product after another x' => ['1xa-2x3', false];
        yield 'capital X' => ['1X2', true];
        yield 'slash before the digits' => ['a/1x2', false];
        yield 'letter and slash before the digits' => ['a/b1x2', true];
    }

    #[Test]
    #[DataProvider('products')]
    public function refusesTheProductsThatWptexturizeWrites(
        string $text,
        bool $isAccepted,
    ): void {
        self::assertSame($isAccepted, (new Grammar())->acceptsSource($text));
    }
}
