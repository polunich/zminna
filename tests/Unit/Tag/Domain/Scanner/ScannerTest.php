<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Tag\Domain\Scanner;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tag\Domain\Scanner\Defect;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Scanner\TagKind;
use Polunich\Zminna\Tag\Domain\Scanner\Tokens;
use Polunich\Zminna\Tag\Domain\Tag;

final class ScannerTest extends TestCase
{
    /**
     * a closing tag without spaces: no shorter text is a tag
     */
    private const SHORTEST_TAG = '((/zminna))';

    /**
     * the count of the parts of a long text:
     * a pattern that backtracks fails on such a text,
     * and a scan that reads what stands before each part again takes minutes
     */
    private const LONG = 100_000;

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function tags(): iterable
    {
        yield 'field of a post' => [
            '((zminna source=post id=616 field=post_title /))',
            'post',
            ['field' => 'post_title', 'id' => '616'],
        ];
        yield 'meta of a post' => [
            '((zminna source=post id=616 meta=quantity /))',
            'post',
            ['id' => '616', 'meta' => 'quantity'],
        ];
        yield 'custom source' => [
            '((zminna source=petstore/pet id=10 field=name /))',
            'petstore/pet',
            ['field' => 'name', 'id' => '10'],
        ];
        yield 'hyphens in a custom source' => [
            '((zminna source=my-plugin/pet-photo id=10 /))',
            'my-plugin/pet-photo',
            ['id' => '10'],
        ];
        yield 'source alone' => ['((zminna source=a /))', 'a', []];
        yield 'arguments in any order' => [
            '((zminna meta=quantity source=post id=616 /))',
            'post',
            ['id' => '616', 'meta' => 'quantity'],
        ];
        yield 'capitals in a value' => [
            '((zminna source=comment id=5 field=comment_author_IP /))',
            'comment',
            ['field' => 'comment_author_IP', 'id' => '5'],
        ];
        yield 'leading underscore in a value' => [
            '((zminna source=post id=616 meta=_ship_date /))',
            'post',
            ['id' => '616', 'meta' => '_ship_date'],
        ];
        yield 'dots in a value' => [
            '((zminna source=a key=b.c.d /))',
            'a',
            ['key' => 'b.c.d'],
        ];
        yield 'digits and underscores in a name' => [
            '((zminna source=a key_2=b /))',
            'a',
            ['key_2' => 'b'],
        ];
        yield 'space after the opening' => [
            '(( zminna source=a /))',
            'a',
            [],
        ];
        yield 'no space before the slash' => [
            '((zminna source=a id=1/))',
            'a',
            ['id' => '1'],
        ];
        yield 'slash after a built-in source' => [
            '((zminna source=a/))',
            'a',
            [],
        ];
        yield 'slash after a custom source' => [
            '((zminna source=a/b/))',
            'a/b',
            [],
        ];
        yield 'space between a custom source and the slash' => [
            '((zminna source=a/b /))',
            'a/b',
            [],
        ];
        yield 'whitespace between the arguments' => [
            '((zminna source=a  id=1 /))',
            'a',
            ['id' => '1'],
        ];
        yield 'no-break space' => [
            "((zminna\u{00A0}source=a\u{00A0}id=1 /))",
            'a',
            ['id' => '1'],
        ];
        yield 'entity of a no-break space' => [
            '((zminna&nbsp;source=a&nbsp;id=1&nbsp;/))',
            'a',
            ['id' => '1'],
        ];
        yield 'entity of a no-break space as JSON escapes it' => [
            '((zminna\u0026nbsp;source=a\u0026nbsp;id=1 /))',
            'a',
            ['id' => '1'],
        ];
        yield 'zero-width space' => [
            "((zminna\u{200B}source=a\u{200B}id=1 /))",
            'a',
            ['id' => '1'],
        ];
        yield 'zero, x and a digit' => [
            '((zminna source=hex id=0x5 /))',
            'hex',
            ['id' => '0x5'],
        ];
        yield 'x and a digit in a word' => [
            '((zminna source=post id=616 meta=x2_quantity /))',
            'post',
            ['id' => '616', 'meta' => 'x2_quantity'],
        ];
        yield 'lowercase wordpress' => [
            '((zminna source=post id=616 meta=wordpress /))',
            'post',
            ['id' => '616', 'meta' => 'wordpress'],
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('tags')]
    public function findsTheTagAndItsParts(
        string $text,
        string $source,
        array $arguments,
    ): void {
        $scanner = new Scanner();

        self::assertSame(
            [[$text, $source, $arguments, false]],
            self::described($scanner->tags("before {$text} after")),
        );
        self::assertEquals(
            new Tokens(
                [2],
                [2 + strlen($text)],
                [new Tag($text, $source, $arguments, false)],
            ),
            $scanner->tokens("..{$text}"),
        );
    }

    /**
     * the text after `source=a key=` up to the end of the tag,
     * with the arguments that the source gets
     *
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function values(): iterable
    {
        $plainValues = [
            'words' => 'New York',
            'time' => 'H:i',
            'letters outside ASCII' => "\u{041A}\u{0438}\u{0457}\u{0432}",
            'character past the first plane' => "a \u{1F600} b",
            'slash' => 'a/b',
            'dots' => '.a..b.',
            'signs' => '~!@#$%^*_+|\\;:,.?',
            'quotes' => 'a "b" c\'s `d`',
            'sequences that WordPress rewrites' => 'a--b - c... 2x3 (tm)',
            'curly quote and dash' => "\u{2019}\u{2014}",
            'words before the name of WordPress' => 'by WordPress',
            'equals sign' => 'a=b',
            'equals signs at an end' => 'MTIz==',
            'spaces around an equals sign' => 'b = c',
            'equals sign after another one' => 'b =c=d',
            'address with a query' => 'https://example.org/?b=c&d=e',
            'ampersand' => 'a & b&c',
            'text like a reference' => 'a &b c; &#x; &#60 &lt',
            'name of no reference' => '&nothing;',
            'number of no character' => '&#0;',
            'less-than sign before no name' => 'a < b <3 <',
            'greater-than sign' => 'a > b -> c',
            'backslashes of a date format' => 'j \d\e F',
            'pair of parentheses' => 'New York (US)',
            'pairs of parentheses' => 'f(g(x)) (b)',
            'closing parenthesis' => 'a) b',
            'parenthesis after a colon' => 'b :) c',
        ];

        foreach ($plainValues as $name => $value) {
            yield $name => ["{$value} /", ['key' => $value]];
            yield "{$name} before another argument" => [
                "{$value} b=1/",
                ['b' => '1', 'key' => $value],
            ];
        }

        yield 'whitespace' => [
            "  b \u{00A0}\u{200B}&nbsp;&amp;#160;\\u00a0c  /",
            ['key' => 'b c'],
        ];
        yield 'slash at the end of a value' => ['b/ /', ['key' => 'b/']];
        yield 'parenthesis closed by the end of the tag' => [
            '(b/',
            ['key' => '(b'],
        ];
        yield 'word before an escaped equals sign' => [
            'b c&#061;d&amp;#61;e /',
            ['key' => 'b c=d=e'],
        ];
        yield 'word with a reference before an equals sign' => [
            'b c&#45;d=e /',
            ['key' => 'b c-d=e'],
        ];

        $references = [
            "'" => ['&#039;', '&#39;', '&#x27;', '&#X27;', '&apos;'],
            '"' => ['&#034;', '&quot;', '\u0022'],
            '<b' => ['&lt;b', '&#060;b', '\u003cb', '\u003Cb'],
            '>' => ['&gt;', '\u003e'],
            '&' => ['&amp;', '&#038;', '&#38;', '\u0026'],
            '[b]' => ['&#091;b&#093;', '&lsqb;b&rsqb;'],
            '((b)' => ['&#040;(b)', '(&#040;b)'],
            '))' => ['&#041;)', '&#041;&#041;'],
            '\\\\' => ['&#092;&#092;', '\u005c\u005c'],
            '--' => ['&#045;-', '\u002d\u002d'],
            'Wordpress' => ['Word&#112;ress'],
            "\u{00E9}" => ['&eacute;', '&#233;', '\u00e9'],
            "\u{1F600}" => ['&#128512;', '&#x1f600;', '\ud83d\ude00'],
        ];

        foreach ($references as $character => $forms) {
            foreach ($forms as $form) {
                $escaped = str_replace('&', '&amp;', $form);
                $inBlock = str_replace('&', '\u0026', $escaped);

                foreach (
                    array_unique([$form, $escaped, $inBlock]) as $written
                ) {
                    yield "{$character} as {$written}" => [
                        "b {$written} c /",
                        ['key' => "b {$character} c"],
                    ];
                }
            }
        }

        yield 'ampersand escaped several times by several codes' => [
            '\u0026amp;#38;#x26;amp;#039; /',
            ['key' => "'"],
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('values')]
    public function findsAValueOfAnyTextOfOneLine(
        string $text,
        array $arguments,
    ): void {
        $tag = "((zminna source=a key={$text}))";

        self::assertSame(
            [[$tag, 'a', $arguments, false]],
            self::described((new Scanner())->tags("({$tag}) (b)")),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function valuesOfOpeningTags(): iterable
    {
        yield 'words' => ['New York', 'New York'];
        yield 'pair of parentheses' => ['New York (US)', 'New York (US)'];
        yield 'space after a slash' => ['a/ ', 'a/'];
    }

    #[Test]
    #[DataProvider('valuesOfOpeningTags')]
    public function findsTheValueOfATagThatOpensAFallback(
        string $text,
        string $value,
    ): void {
        $tag = "((zminna source=a key={$text}))";

        self::assertSame(
            [[$tag, 'a', ['key' => $value], true]],
            self::described((new Scanner())->tags("({$tag}) (b)")),
        );
    }

    /**
     * @return iterable<string, array{
     *     string,
     *     array<string, string>,
     *     string|null,
     *     array<string, string>,
     * }>
     */
    public static function formattedTags(): iterable
    {
        yield 'formatter alone' => [
            '((zminna source=post id=1 format=number /))',
            ['id' => '1'],
            'number',
            [],
        ];
        yield 'arguments of the formatter sorted by name' => [
            '((zminna format_rounding_mode=half_even source=post format=currency'
                . ' format_decimals=2 id=1 /))',
            ['id' => '1'],
            'currency',
            ['decimals' => '2', 'rounding_mode' => 'half_even'],
        ];
        yield 'custom formatter' => [
            '((zminna source=acme/price sku=a1 format=acme/price-range /))',
            ['sku' => 'a1'],
            'acme/price-range',
            [],
        ];
        yield 'arguments of a formatter without a formatter' => [
            '((zminna source=post id=1 format_decimals=2 /))',
            ['id' => '1'],
            null,
            ['decimals' => '2'],
        ];
    }

    /**
     * @param array<string, string> $arguments
     * @param array<string, string> $formatArguments
     */
    #[Test]
    #[DataProvider('formattedTags')]
    public function findsTheFormatterAndItsArgumentsApartFromThoseOfTheSource(
        string $text,
        array $arguments,
        ?string $format,
        array $formatArguments,
    ): void {
        $tags = (new Scanner())->tags($text);

        self::assertCount(1, $tags);
        self::assertSame($arguments, $tags[0]->arguments());
        self::assertSame($format, $tags[0]->format());
        self::assertSame($formatArguments, $tags[0]->formatArguments());
    }

    #[Test]
    public function findsATagWithoutAFormatterOrItsArguments(): void
    {
        $tags = (new Scanner())->tags('((zminna source=post id=1 /))');

        self::assertCount(1, $tags);
        self::assertNull($tags[0]->format());
        self::assertSame([], $tags[0]->formatArguments());
    }

    /**
     * @return iterable<string, array{string, string, array<string, string>}>
     */
    public static function openingTags(): iterable
    {
        yield 'arguments' => [
            '((zminna source=petstore/pet id=10 field=name))',
            'petstore/pet',
            ['field' => 'name', 'id' => '10'],
        ];
        yield 'space before the closing' => [
            '((zminna source=a id=1 ))',
            'a',
            ['id' => '1'],
        ];
        yield 'custom source alone' => [
            '((zminna source=a/b))',
            'a/b',
            [],
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('openingTags')]
    public function findsATagThatOpensAFallback(
        string $text,
        string $source,
        array $arguments,
    ): void {
        $scanner = new Scanner();

        self::assertSame(
            [[$text, $source, $arguments, true]],
            self::described($scanner->tags("before {$text} after")),
        );
        self::assertEquals(
            new Tokens(
                [2],
                [2 + strlen($text)],
                [new Tag($text, $source, $arguments, true)],
            ),
            $scanner->tokens("..{$text}"),
        );
    }

    /**
     * each text that starts as a tag and is none,
     * with the defect and the offset where it stands
     *
     * @return iterable<string, array{string, Defect, int}>
     */
    public static function defectiveTexts(): iterable
    {
        yield 'no source' => ['((zminna id=1 /))', Defect::MissingSource, 17];
        yield 'two sources' => [
            '((zminna source=a source=b /))',
            Defect::DuplicateArgument,
            18,
        ];
        yield 'two formatters' => [
            '((zminna source=a format=number format=date /))',
            Defect::DuplicateArgument,
            32,
        ];
        yield 'empty formatter' => [
            '((zminna source=a format= /))',
            Defect::InvalidValue,
            25,
        ];
        yield 'dot in the formatter' => [
            '((zminna source=a format=a.b /))',
            Defect::InvalidValue,
            25,
        ];
        yield 'prefix of an argument of the formatter alone' => [
            '((zminna source=a format_=2 /))',
            Defect::InvalidName,
            18,
        ];
        yield 'argument of the formatter twice' => [
            '((zminna source=a format_decimals=1 format_decimals=2 /))',
            Defect::DuplicateArgument,
            36,
        ];
        yield 'empty argument of the formatter' => [
            '((zminna source=a format_decimals= /))',
            Defect::InvalidValue,
            34,
        ];
        yield 'name twice' => [
            '((zminna source=a id=1 id=2 /))',
            Defect::DuplicateArgument,
            23,
        ];
        yield 'name without a value' => [
            '((zminna source=a flag /))',
            Defect::MissingEqualsSign,
            18,
        ];
        yield 'name without a value first' => [
            '((zminna flag source=a /))',
            Defect::MissingEqualsSign,
            9,
        ];
        yield 'empty value' => [
            '((zminna source=a id= /))',
            Defect::InvalidValue,
            21,
        ];
        yield 'empty source' => [
            '((zminna source= /))',
            Defect::InvalidValue,
            16,
        ];
        yield 'capital in a name' => [
            '((zminna source=a Id=1 /))',
            Defect::InvalidName,
            18,
        ];
        yield 'hyphen in a name' => [
            '((zminna source=a a-b=1 /))',
            Defect::InvalidName,
            18,
        ];
        yield 'leading digit in a name' => [
            '((zminna source=a 2a=1 /))',
            Defect::InvalidName,
            18,
        ];
        yield 'letter outside ASCII in a name' => [
            "((zminna source=a \u{0446}\u{0456}\u{043D}\u{0430}=1 /))",
            Defect::InvalidName,
            18,
        ];
        yield 'space around the equals sign' => [
            '((zminna source=a id =1 /))',
            Defect::MissingEqualsSign,
            18,
        ];
        yield 'other character for the equals sign' => [
            '((zminna source=a id:1 /))',
            Defect::MissingEqualsSign,
            18,
        ];
        yield 'other character for the equals sign of the source' => [
            '((zminna source:a /))',
            Defect::MissingEqualsSign,
            9,
        ];
        yield 'space between the slash and the closing' => [
            '((zminna source=a / ))',
            Defect::MissingEnd,
            18,
        ];
        yield 'two slashes' => ['((zminna source=a//))', Defect::MissingEnd, 17];
        yield 'three parts in the source' => [
            '((zminna source=a/b/c /))',
            Defect::MissingEnd,
            19,
        ];
        yield 'leading slash in the source' => [
            '((zminna source=/a /))',
            Defect::InvalidValue,
            16,
        ];
        yield 'dot in the source' => [
            '((zminna source=a.b /))',
            Defect::InvalidValue,
            16,
        ];
        yield 'vertical bar' => [
            '((zminna source=a | fallback))',
            Defect::MissingEnd,
            18,
        ];
        yield 'vertical bar before the slash' => [
            '((zminna source=a |/))',
            Defect::MissingEnd,
            18,
        ];
        yield 'no whitespace after the tag name' => [
            '((zminnasource=a /))',
            Defect::MissingWhitespace,
            8,
        ];
        yield 'tag name alone' => ['((zminna /))', Defect::MissingSource, 12];
        yield 'tab for a space' => [
            "((zminna\tsource=a /))",
            Defect::MissingWhitespace,
            8,
        ];
        yield 'letter outside ASCII in the source' => [
            "((zminna source=\u{0446}\u{0456}\u{043D}\u{0430} /))",
            Defect::InvalidValue,
            16,
        ];
        yield 'one closing parenthesis' => [
            '((zminna source=a /)',
            Defect::MissingEnd,
            18,
        ];
        yield 'no closing' => ['((zminna source=a', Defect::MissingEnd, 17];
        yield 'parentheses before the closing' => [
            '((zminna source=a (( /))',
            Defect::MissingEnd,
            18,
        ];
        yield 'parentheses after a value' => [
            '((zminna source=a(( /))',
            Defect::MissingEnd,
            17,
        ];

        $ends = [
            'space' => ' ',
            'tab' => "\t",
            'carriage return' => "\r",
            'line feed' => "\n",
            'entity of a space' => '&nbsp;',
            'escaped entity of a space' => '\u0026nbsp;',
            'no-break space' => "\u{00A0}",
            'zero-width space' => "\u{200B}",
            'opening parenthesis' => '(',
            'closing parenthesis' => ')',
            'slash' => '/',
        ];

        foreach ($ends as $name => $end) {
            yield "word outside the grammar that ends at a {$name}" => [
                "((zminna source=a Id{$end}b=1 /))",
                Defect::MissingEnd,
                18,
            ];
        }

        yield 'double hyphen in the source' => [
            '((zminna source=ship--date /))',
            Defect::InvalidValue,
            16,
        ];
        yield 'name outside the grammar after a value' => [
            '((zminna source=a id=1 2 Id=1 /))',
            Defect::InvalidName,
            25,
        ];
        yield 'name outside ASCII after a value' => [
            "((zminna source=a id=1 \u{0446}\u{0456}=1 /))",
            Defect::InvalidName,
            23,
        ];
        yield 'name with a combining mark after a value' => [
            "((zminna source=a id=1 \u{0438}\u{0306}=1 /))",
            Defect::InvalidName,
            23,
        ];
        yield 'Wordpress' => [
            '((zminna source=a meta=a Wordpress b=c /))',
            Defect::InvalidValue,
            25,
        ];
        yield 'escaped space alone for a value' => [
            '((zminna source=a id=&nbsp; /))',
            Defect::InvalidValue,
            21,
        ];
        yield 'opening bracket' => [
            '((zminna source=a id=b[0 /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'closing bracket' => [
            '((zminna source=a id=b] /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'start of an element' => [
            '((zminna source=a id=b<em c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'start of an element in capitals' => [
            '((zminna source=a id=b<EM c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'start of a comment' => [
            '((zminna source=a id=b<!-- c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'start of a processing instruction' => [
            '((zminna source=a id=b<?c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'end of the element of the tag' => [
            '((zminna source=a id=b</p> /))',
            Defect::MissingEnd,
            22,
        ];
        yield 'two backslashes' => [
            '((zminna source=a id=b\\\\c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'backslash before a quote' => [
            '((zminna source=a id=b\\"c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'backslash before the reference of a quote' => [
            '((zminna source=a id=b\\&quot;c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'reference to a dash' => [
            '((zminna source=a id=b&#8211;c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'reference to a curly quote by its name' => [
            '((zminna source=a id=b&rsquo;c /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'reference to a multiplication sign' => [
            '((zminna source=a id=1&#215;2 /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'reference to a trademark sign' => [
            '((zminna source=a id=b&#8482; /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'reference to a line feed' => [
            '((zminna source=a id=b&#10;c /))',
            Defect::InvalidValue,
            21,
        ];
        yield 'half of a character in an escape of JSON' => [
            '((zminna source=a id=b\ud83dc /))',
            Defect::InvalidValue,
            22,
        ];
        yield 'bytes that are not UTF-8' => [
            "((zminna source=a id=b\xFFc /))",
            Defect::InvalidValue,
            21,
        ];
        yield 'line feed in a value' => [
            "((zminna source=a id=b\nc /))",
            Defect::MissingEnd,
            22,
        ];
        yield 'tab in a value' => [
            "((zminna source=a id=b\tc /))",
            Defect::MissingEnd,
            22,
        ];
        yield 'delete character in a value' => [
            "((zminna source=a id=b\x7Fc /))",
            Defect::MissingEnd,
            22,
        ];
        yield 'two opening parentheses in a value' => [
            '((zminna source=a id=b((c)) /))',
            Defect::MissingEnd,
            22,
        ];
        yield 'opening parenthesis without its pair before the closing' => [
            '((zminna source=a id=(b))',
            Defect::MissingEnd,
            25,
        ];
        yield 'product after the slash of the source' => [
            '((zminna source=acme/1x2 /))',
            Defect::InvalidValue,
            16,
        ];
        yield 'closing tag with two spaces before the closing' => [
            '((/zminna  ))',
            Defect::MissingEnd,
            10,
        ];
        yield 'closing tag with an argument' => [
            '((/zminna source=a))',
            Defect::MissingEnd,
            10,
        ];
        yield 'closing tag with one closing parenthesis' => [
            '((/zminna)',
            Defect::MissingEnd,
            9,
        ];
    }

    #[Test]
    #[DataProvider('defectiveTexts')]
    public function findsTheDefectOfATextThatStartsAsATag(
        string $text,
        Defect $defect,
        int $offset,
    ): void {
        $scanner = new Scanner();

        self::assertSame([], $scanner->tags("before {$text} after"));
        self::assertEquals(
            new Tokens([], [], [], [2], [2 + $offset], [$defect]),
            $scanner->tokens("..{$text}"),
        );
    }

    /**
     * texts that resemble a tag but do not start as one,
     * so that they have no defect either
     *
     * @return iterable<string, array{string}>
     */
    public static function otherTexts(): iterable
    {
        yield 'two spaces after the opening' => ['((  zminna source=a /))'];
        yield 'capital tag name' => ['((Zminna source=a /))'];
        yield 'no tag name' => ['((source=a /))'];
        yield 'one opening parenthesis' => ['(zminna source=a /))'];
        yield 'space after the slash of a closing tag' => ['((/ zminna))'];
        yield 'capital tag name of a closing tag' => ['((/Zminna))'];
    }

    #[Test]
    #[DataProvider('otherTexts')]
    public function findsNothingInATextThatStartsAsNoTag(string $text): void
    {
        self::assertEquals(new Tokens(), (new Scanner())->tokens($text));
    }

    #[Test]
    public function tellsWhetherATextMayHoldATag(): void
    {
        self::assertTrue(Scanner::mayFindTags('a ((/zminna)) b'));
        self::assertTrue(Scanner::mayFindTags('((zminna source=a /))'));
        self::assertFalse(Scanner::mayFindTags('a ((Zminna source=a /))'));
        self::assertFalse(Scanner::mayFindTags(''));
    }

    #[Test]
    public function findsATagAfterADefect(): void
    {
        $tokens = (new Scanner())->tokens(
            '((zminna source=a ((zminna source=b /))',
        );

        self::assertSame([18], $tokens->starts);
        self::assertSame([0], $tokens->defectStarts);
        self::assertSame([18], $tokens->defectEnds);
        self::assertSame([Defect::MissingEnd], $tokens->defects);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function closingTags(): iterable
    {
        yield 'closing tag' => ['((/zminna))'];
        yield 'space after the opening' => ['(( /zminna))'];
        yield 'space before the closing' => ['((/zminna ))'];
        yield 'both spaces' => ['(( /zminna ))'];
    }

    #[Test]
    #[DataProvider('closingTags')]
    public function findsAClosingTagThatCarriesNoArguments(string $text): void
    {
        $scanner = new Scanner();

        self::assertSame([], $scanner->tags($text));
        self::assertEquals(
            new Tokens([2], [2 + strlen($text)], [null]),
            $scanner->tokens("..{$text}"),
        );
    }

    #[Test]
    public function findsTheShortestTagAsAClosingTag(): void
    {
        self::assertEquals(
            new Tokens([0], [strlen(self::SHORTEST_TAG)], [null]),
            (new Scanner())->tokens(self::SHORTEST_TAG),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function shortestTagWithoutAByte(): iterable
    {
        for ($i = 0; $i < strlen(self::SHORTEST_TAG); $i++) {
            yield "without byte {$i}" => [
                substr_replace(self::SHORTEST_TAG, '', $i, 1),
            ];
        }
    }

    #[Test]
    #[DataProvider('shortestTagWithoutAByte')]
    public function findsNoTagInTheShortestTagWithoutAByte(
        string $text,
    ): void {
        self::assertSame([], (new Scanner())->tokens($text)->starts);
    }

    #[Test]
    public function findsEveryTagInOrderWithItsKind(): void
    {
        $text = '((zminna source=a))x((zminna source=b /))((/zminna))'
            . ' ((/zminna))((zminna source=c))';

        $tokens = (new Scanner())->tokens($text);

        self::assertEquals(
            new Tokens([0, 20, 41, 53, 64], [19, 41, 52, 64, 83], [
                new Tag('((zminna source=a))', 'a', [], true),
                new Tag('((zminna source=b /))', 'b', [], false),
                null,
                null,
                new Tag('((zminna source=c))', 'c', [], true),
            ]),
            $tokens,
        );
        self::assertSame(
            [
                TagKind::OpeningTag,
                TagKind::SelfClosingTag,
                TagKind::ClosingTag,
                TagKind::ClosingTag,
                TagKind::OpeningTag,
            ],
            $tokens->kinds,
        );
    }

    #[Test]
    public function findsEveryTagInOrderWithRepetitions(): void
    {
        $text = '((zminna source=a /)) and ((zminna source=b))x((/zminna)),'
            . ' again ((zminna source=a /))';

        self::assertSame(
            [
                ['((zminna source=a /))', 'a', [], false],
                ['((zminna source=b))', 'b', [], true],
                ['((zminna source=a /))', 'a', [], false],
            ],
            self::described((new Scanner())->tags($text)),
        );
    }

    #[Test]
    public function findsTheTagInsideOtherParentheses(): void
    {
        self::assertSame(
            [['((zminna source=a /))', 'a', [], false]],
            self::described((new Scanner())->tags('(((zminna source=a /)))')),
        );
    }

    #[Test]
    public function findsTheInnerTagOfANestedOne(): void
    {
        $text = '((zminna source=((zminna source=a /)) /))';

        self::assertSame(
            [['((zminna source=a /))', 'a', [], false]],
            self::described((new Scanner())->tags($text)),
        );
    }

    #[Test]
    public function findsTagsAmongBytesThatAreNotUtf8(): void
    {
        self::assertSame(
            [['((zminna source=a /))', 'a', [], false]],
            self::described(
                (new Scanner())->tags("\xFF((zminna source=a /))\xFE"),
            ),
        );
    }

    /**
     * parts of long values, each read as it is
     *
     * @return iterable<string, array{string}>
     */
    public static function partsOfLongValues(): iterable
    {
        yield 'dots' => ['a.'];
        yield 'words' => ['a '];
        yield 'letters outside ASCII' => ["\u{0446}"];
        yield 'equals signs' => ['b='];
        yield 'equals signs after no word' => [' ?b='];
        yield 'ampersands' => ['&a'];
        yield 'pairs of parentheses' => ['(a)'];
        yield 'backslashes' => ['\a'];
        yield 'less-than signs' => ['< '];
    }

    #[Test]
    #[DataProvider('partsOfLongValues')]
    public function findsALongTagWithoutFailing(string $part): void
    {
        $value = 'a' . str_repeat($part, self::LONG) . 'b';

        $tags = (new Scanner())->tags("((zminna source=a key={$value} /))");

        self::assertCount(1, $tags);
        // no message of a failure prints the value
        self::assertTrue(['key' => $value] === $tags[0]->arguments());
    }

    /**
     * no `=` follows a word, as `?` is no part of one.
     * a scan that reads the text from the space on again at each `=`
     * takes minutes only with ten times `LONG` of them
     */
    #[Test]
    public function findsALongTagOfEqualsSignsAfterNoWord(): void
    {
        $value = 'a ?' . str_repeat('=', 10 * self::LONG);

        $tags = (new Scanner())->tags("((zminna source=a key={$value} /))");

        self::assertCount(1, $tags);
        // no message of a failure prints the value
        self::assertTrue(['key' => $value] === $tags[0]->arguments());
    }

    #[Test]
    public function findsAnAmpersandThatIsEscapedManyTimes(): void
    {
        $text = '&' . str_repeat('amp;', self::LONG) . '#039;';

        self::assertSame(
            [['key' => "'"]],
            array_map(
                static fn(Tag $tag): array => $tag->arguments(),
                (new Scanner())->tags("((zminna source=a key={$text} /))"),
            ),
        );
    }

    #[Test]
    #[DataProvider('partsOfLongValues')]
    public function findsNoTagInALongOpenTagWithoutFailing(string $part): void
    {
        $text = '((zminna source=a key=' . str_repeat($part, self::LONG);

        self::assertSame([], (new Scanner())->tags($text));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function startsOfTags(): iterable
    {
        yield 'name' => ['((zminna '];
        yield 'value' => ['((zminna source=a key=b '];
        yield 'parenthesis' => ['((zminna source=a key=('];
        yield 'ampersand' => ['((zminna source=a key=&amp;'];
    }

    #[Test]
    #[DataProvider('startsOfTags')]
    public function findsEachOfManyOpenTagsWithoutFailing(string $start): void
    {
        $tokens = (new Scanner())->tokens(str_repeat($start, self::LONG));

        self::assertSame([], $tokens->starts);
        self::assertCount(self::LONG, $tokens->defects);
    }

    /**
     * @param list<Tag> $tags
     *
     * @return list<array{string, string, array<string, string>, bool}>
     */
    private static function described(array $tags): array
    {
        return array_map(
            static fn(Tag $tag): array => [
                $tag->text(),
                $tag->source(),
                $tag->arguments(),
                $tag->opensFallback(),
            ],
            $tags,
        );
    }
}
