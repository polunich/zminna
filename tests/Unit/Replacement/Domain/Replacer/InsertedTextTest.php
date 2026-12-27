<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\Replacer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\Replacer\InsertedText;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Shared\Domain\PcreException;
use Polunich\Zminna\Tests\BacktrackLimit;

final class InsertedTextTest extends TestCase
{
    /**
     * the placeholder that an insertion takes the place of
     */
    private const PLACEHOLDER = 'ZmInNa0Z';

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function joins(): iterable
    {
        yield 'the name of a shortcode' => [
            '[',
            'gallery',
            ']',
            '&#x5B;gallery]',
        ];
        yield 'the rest of the name of a shortcode' => [
            'a [gal',
            'lery',
            ' id=1]',
            'a &#x5B;gallery id=1]',
        ];
        yield 'the name of the end of a shortcode' => [
            '[/',
            'b',
            ']',
            '&#x5B;/b]',
        ];
        yield 'a whole address alone on its line' => [
            "a\n",
            'https://example.org/a',
            "\nb",
            "a\nhttps:/&#x2F;example.org/a\nb",
        ];
        yield 'the end of an address alone on its line' => [
            'https://example.org/',
            'a',
            '',
            'https:/&#x2F;example.org/a',
        ];
        yield 'an address alone in its paragraph' => [
            '<p class="a"> ',
            'http://example.org',
            ' </p>',
            '<p class="a"> http:/&#x2F;example.org </p>',
        ];
        yield 'an address alone in a paragraph without attributes' => [
            '<p>',
            'https://example.org',
            '</p>',
            '<p>https:/&#x2F;example.org</p>',
        ];
        yield 'the name of an element' => ['<', 'b', '>', '&lt;b>'];
        yield 'the end tag of an element' => ['</', 'b', '>', '&lt;/b>'];
        yield 'the rest of the name of an element' => [
            '<b',
            'r',
            '>',
            '&lt;br>',
        ];
        yield 'a tag' => [
            '((zminna source=',
            'a',
            ' /))',
            '(&#x28;zminna source=a /))',
        ];
        yield 'a tag by its second parenthesis' => [
            '(',
            '(',
            'zminna source=a /))',
            '(&#x28;zminna source=a /))',
        ];
    }

    /**
     * a reference takes the place of a character
     * without which the rest is text alone
     */
    #[Test]
    #[DataProvider('joins')]
    public function makesNothingButTextOfAnInsertionAndTheTextAroundIt(
        string $before,
        string $insertion,
        string $after,
        string $escapedText,
    ): void {
        self::assertSame(
            $escapedText,
            self::escapedText(
                TextSink::inText(0, 0),
                $before,
                $insertion,
                $after,
            ),
        );
    }

    /**
     * an insertion of nothing joins the parts of the text around it
     */
    #[Test]
    public function makesNothingButTextOfThePartsAroundAnEmptyInsertion(): void
    {
        $sink = TextSink::inText(0, 0);

        self::assertSame(
            'a &#x5B;gallery]',
            self::escapedText($sink, 'a [gal', '', 'lery]'),
        );
        self::assertSame(
            '&lt;script>',
            self::escapedText($sink, '<', '', 'script>'),
        );
        self::assertSame(
            '&lt;!-&#x2D;',
            self::escapedText($sink, '<', '', '!--'),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textsOfAuthors(): iterable
    {
        yield 'a shortcode' => ['[gallery] ', ' [/gallery]'];
        yield 'an address alone on its line' => [
            "https://example.org/a\n",
            "\nhttps://example.org/b",
        ];
        yield 'an address alone in its paragraph' => [
            '<p>https://example.org/a</p>',
            '<p>https://example.org/b</p>',
        ];
        yield 'a block' => [
            '<!-- wp:paragraph --><p>',
            '</p><!-- /wp:paragraph -->',
        ];
        yield 'a comment' => ['<!-- a --> ', ' <!-- b -->'];
        yield 'what a browser reads as a comment' => ['</ ', '>'];
        yield 'elements' => ['<b class="a">', '</b><br/>'];
        yield 'a tag' => [
            '((zminna source=a /)) ',
            ' ((/zminna))',
        ];
        yield 'an address that is not alone' => [
            'see https://example.org/',
            ' now',
        ];
    }

    #[Test]
    #[DataProvider('textsOfAuthors')]
    public function keepsWhatTheTextHeldWithItsPlaceholders(
        string $before,
        string $after,
    ): void {
        $values = ['', 'a value', 'a longer value than the placeholder'];

        foreach ($values as $value) {
            self::assertSame(
                $before . $value . $after,
                self::escapedText(
                    TextSink::inText(0, 0),
                    $before,
                    $value,
                    $after,
                ),
            );
        }
    }

    #[Test]
    public function keepsAnAddressThatIsNotAloneOnItsLine(): void
    {
        self::assertSame(
            'see https://example.org/a',
            self::escapedText(
                TextSink::inText(0, 0),
                'see ',
                'https://example.org/a',
                '',
            ),
        );
    }

    /**
     * an insertion may make the same shortcode
     * that the author wrote elsewhere in the text:
     * only its place tells the two apart
     */
    #[Test]
    public function tellsWhatTheTextHeldByItsPlace(): void
    {
        $text = new InsertedText();
        $sink = TextSink::inText(0, 0);
        $text->add('[b] [');
        $text->insert('b', $sink, self::PLACEHOLDER);
        $text->add('] ');
        $text->insert('', $sink, self::PLACEHOLDER);
        $text->add('[b]');

        self::assertSame('[b] &#x5B;b] [b]', $text->escapedText()->text);
    }

    /**
     * an insertion is no text of the author,
     * also where it equals what it takes the place of
     */
    #[Test]
    public function takesNoInsertionForWhatItReplaces(): void
    {
        $text = new InsertedText();
        $text->insert('[b]', TextSink::inText(0, 0), '[b]');

        self::assertSame('&#x5B;b]', $text->escapedText()->text);
    }

    #[Test]
    public function makesNothingButTextOfInsertionsSideBySide(): void
    {
        $text = new InsertedText();
        $sink = TextSink::inText(0, 0);
        $text->add('[');
        $text->insert('gal', $sink, self::PLACEHOLDER);
        $text->insert('', $sink, self::PLACEHOLDER);
        $text->insert('lery', $sink, self::PLACEHOLDER);
        $text->add(']');

        self::assertSame('&#x5B;gallery]', $text->escapedText()->text);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function joinsInAComment(): iterable
    {
        yield 'the end of the comment' => [
            '<!-- a --',
            '',
            '> b -->',
            '<!-- a --&gt; b -->',
        ];
        yield 'the end of the comment by its hyphens' => [
            '<!-- a -',
            '-',
            '> b -->',
            '<!-- a --&gt; b -->',
        ];
        yield 'the end of the comment with an exclamation mark' => [
            '<!-- a --',
            '!',
            '> b -->',
            '<!-- a --!&gt; b -->',
        ];
        yield 'the start of another comment' => [
            '<!-- <!-',
            '-',
            ' -->',
            '<!-- <!-&#x2D; -->',
        ];
        yield 'an element' => ['<!-- <', 'b', '> -->', '<!-- &lt;b> -->'];
    }

    #[Test]
    #[DataProvider('joinsInAComment')]
    public function endsNoCommentByAnInsertion(
        string $before,
        string $insertion,
        string $after,
        string $escapedText,
    ): void {
        self::assertSame(
            $escapedText,
            self::escapedText(
                TextSink::inComment(0),
                $before,
                $insertion,
                $after,
            ),
        );
    }

    /**
     * a bogus comment ends at its first `>`, whatever stands before it,
     * so that the insertion makes no end that the placeholder did not have
     */
    #[Test]
    public function keepsTheEndOfABogusComment(): void
    {
        self::assertSame(
            '<?a -->',
            self::escapedText(TextSink::inBogusComment(0), '<?', 'a', ' -->'),
        );
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function joinsInADelimiter(): iterable
    {
        yield 'a shortcode' => [
            '<!-- wp:a {"b":"[',
            'c',
            ']"} -->',
            '<!-- wp:a {"b":"\u0026#x5B;c]"} -->',
        ];
        yield 'an element written as WordPress escapes it' => [
            '<!-- wp:a {"b":"\u003c',
            'c',
            '\u003e"} -->',
            '<!-- wp:a {"b":"\u0026lt;c\u003e"} -->',
        ];
        yield 'the start of a comment' => [
            '<!-- wp:a {"b":"\u003c!\u002d',
            '\u002d',
            '"} -->',
            '<!-- wp:a {"b":"\u003c!\u002d\u0026#x2D;"} -->',
        ];
        yield 'an escape that a backslash turns into text' => [
            '<!-- wp:a {"b":"\\\\u003c',
            'c',
            '"} -->',
            '<!-- wp:a {"b":"\\\\u003cc"} -->',
        ];
        yield 'an escape that an empty insertion makes of a backslash' => [
            '<!-- wp:a {"b":"\\',
            '',
            '\\\\u003cc"} -->',
            '<!-- wp:a {"b":"\\\\\u0026lt;c"} -->',
        ];
        yield 'an escape after an escaped backslash' => [
            '<!-- wp:a {"b":"\\\\\u003c',
            'c',
            '"} -->',
            '<!-- wp:a {"b":"\\\\\u0026lt;c"} -->',
        ];
        yield 'an escape in a word that starts as one a backslash escapes' => [
            '<!-- wp:a {"b":"\\\\u003ca\u003c',
            'c',
            '"} -->',
            '<!-- wp:a {"b":"\\\\u003ca\u0026lt;c"} -->',
        ];
    }

    /**
     * WordPress decodes the JSON of a delimiter
     * and prints a string of it as HTML, so that a reference in it
     * is escaped for the JSON as well
     */
    #[Test]
    #[DataProvider('joinsInADelimiter')]
    public function makesNothingButTextInTheDelimiterOfABlock(
        string $before,
        string $insertion,
        string $after,
        string $escapedText,
    ): void {
        self::assertSame(
            $escapedText,
            self::escapedText(
                TextSink::inBlockDelimiter(0),
                $before,
                $insertion,
                $after,
            ),
        );
    }

    /**
     * the backslashes before an escape, more of them
     * than the default limit of backtracking of PHP has steps,
     * and the escape as the delimiter holds it then
     *
     * @return iterable<string, array{int, string}>
     */
    public static function longRunsOfBackslashes(): iterable
    {
        yield 'each of which another one escapes' => [2_000_000, '\u0026lt;'];
        yield 'the last of which escapes the first of the escape' => [
            2_000_001,
            '\u003c',
        ];
    }

    #[Test]
    #[DataProvider('longRunsOfBackslashes')]
    public function readsAnEscapeAfterALongRunOfBackslashes(
        int $backslashCount,
        string $escape,
    ): void {
        $start = '<!-- wp:a {"b":"' . str_repeat('\\', $backslashCount);

        self::assertSame(
            "{$start}{$escape}c\"} -->",
            self::escapedText(
                TextSink::inBlockDelimiter(0),
                $start . '\u003c',
                'c',
                '"} -->',
            ),
        );
    }

    /**
     * nothing tells then what the insertion makes of the text around it
     */
    #[Test]
    public function givesNoTextWhereTheEngineGivesUpASearch(): void
    {
        $this->expectException(PcreException::class);
        $this->expectExceptionMessage('Backtrack limit exhausted');

        BacktrackLimit::exhaustedIn(static fn(): string => self::escapedText(
            TextSink::inText(0, 0),
            '<p>[a] &lt; <',
            'b',
            '> <!-- c --></p>',
        ));
    }

    /**
     * the colon stands before the JSON of the delimiter,
     * so that its reference is one of HTML
     */
    #[Test]
    public function makesNoDelimiterOfABlockWithAnInsertion(): void
    {
        self::assertSame(
            '<!-- wp&#x3A;html -->',
            self::escapedText(
                TextSink::inBlockDelimiter(0),
                '<!-- wp:',
                'html',
                ' -->',
            ),
        );
        self::assertSame(
            '<!-- wp&#x3A;html -->',
            self::escapedText(
                TextSink::inComment(0),
                '<!-- w',
                'p',
                ':html -->',
            ),
        );
    }

    /**
     * the script reads JSON, where a reference would show as it is
     */
    #[Test]
    public function writesAnEscapeInTheTextOfAScript(): void
    {
        self::assertSame(
            '{"alt":"\u005bgallery]"}',
            self::escapedText(
                TextSink::inInteractivityContext(
                    0,
                    'data-wp-context',
                    "$['alt']",
                ),
                '{"alt":"[',
                'gallery',
                ']"}',
            ),
        );
    }

    /**
     * in a run of text no reader decodes an escape of JSON,
     * and a `>` ends no comment
     */
    #[Test]
    public function keepsWhatIsTextOutsideADelimiterAndAComment(): void
    {
        $sink = TextSink::inText(0, 0);

        self::assertSame(
            '\u003cb',
            self::escapedText($sink, '\u003c', 'b', ''),
        );
        self::assertSame(
            'a --> b',
            self::escapedText($sink, 'a -', '-', '> b'),
        );
    }

    #[Test]
    public function givesATextWithoutInsertionsAsItIs(): void
    {
        $text = new InsertedText();
        $text->add('[gallery] ');
        $text->add('<b>');

        self::assertSame('[gallery] <b>', $text->escapedText()->text);
    }

    /**
     * @return iterable<
     *     string,
     *     array{TextSink, string, string, string, list<string>},
     * >
     */
    public static function references(): iterable
    {
        $text = TextSink::inText(0, 0);

        yield 'of a value' => [
            $text,
            'a ',
            '&#x5B;b&#x5D;',
            '',
            ['&#x5B;', '&#x5D;'],
        ];
        yield 'of what a value makes of the text around it' => [
            $text,
            '[',
            'gallery',
            ']',
            ['&#x5B;'],
        ];
        yield 'of a value in the delimiter of a block' => [
            TextSink::inBlockDelimiter(0),
            '<!-- wp:a {"b":"',
            '\u0026#x5B;c',
            '"} -->',
            ['&#x5B;'],
        ];
        yield 'of what a value makes in the delimiter of a block' => [
            TextSink::inBlockDelimiter(0),
            '<!-- wp:a {"b":"[',
            'gallery',
            ']"} -->',
            ['&#x5B;'],
        ];
        yield 'none of the author' => [$text, '&#x5B;a&#x5D; ', 'b', '', []];
        yield 'none where a script reads an escape' => [
            TextSink::inInteractivityContext(
                0,
                'data-wp-context',
                "$['alt']",
            ),
            '{"alt":"[',
            'gallery',
            ']"}',
            [],
        ];
    }

    /**
     * code that makes a plain text of the HTML leaves them in it
     *
     * @param list<string> $references
     */
    #[Test]
    #[DataProvider('references')]
    public function namesTheReferencesThatItWrites(
        TextSink $sink,
        string $before,
        string $insertion,
        string $after,
        array $references,
    ): void {
        $text = new InsertedText();
        $text->add($before);
        $text->insert($insertion, $sink, self::PLACEHOLDER);
        $text->add($after);

        self::assertSame(
            $references,
            $text->escapedText()->characterReferences,
        );
    }

    private static function escapedText(
        TextSink $sink,
        string $before,
        string $insertion,
        string $after,
    ): string {
        $text = new InsertedText();
        $text->add($before);
        $text->insert($insertion, $sink, self::PLACEHOLDER);
        $text->add($after);

        return $text->escapedText()->text;
    }
}
