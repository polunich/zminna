<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Tag\Domain\Writer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tag\Domain\Writer\ValueWriter;

final class ValueWriterTest extends TestCase
{
    /**
     * each value with what a tag holds for it
     *
     * @return iterable<string, array{string, string}>
     */
    public static function values(): iterable
    {
        $plainValues = [
            'word' => 'post_title',
            'words' => 'New York',
            'time' => 'H:i',
            'letters outside ASCII' => "\u{041A}\u{0438}\u{0457}\u{0432}",
            'dots and slashes' => '.a..b/',
            'signs without a meaning' => '!@#$%^*_+-={}|/:;,.?~',
            'curly quote and dash' => "\u{2019}\u{2014}",
            'address' => 'https://example.org/?b=c',
            'spaces around an equals sign' => 'b = c',
            'pairs of parentheses' => 'f(g(x)) (a)(b)',
            'the name of WordPress' => 'by WordPress',
            'letters around x' => 'max 2x x3',
            'word with a digit after 8' => 'a 8 b 81',
        ];

        foreach ($plainValues as $name => $value) {
            yield $name => [$value, $value];
        }

        yield 'ampersands' => ['AT&T & b', 'AT&amp;T &amp; b'];
        yield 'quotes' => [
            'a "b" c\'s `d`',
            'a &amp;#034;b&amp;#034; c&amp;#039;s &amp;#096;d&amp;#096;',
        ];
        yield 'markup' => ['<b>', '&amp;#060;b&amp;#062;'];
        yield 'shortcode' => ['[b]', '&amp;#091;b&amp;#093;'];
        yield 'backslashes' => ['j \d', 'j &amp;#092;d'];
        yield 'equals signs after words' => [
            'a b=1 c=2=3',
            'a b&amp;#061;1 c&amp;#061;2=3',
        ];
        yield 'equals sign after a number' => ['a 2=b', 'a 2&amp;#061;b'];
        yield 'equals sign after a word outside ASCII' => [
            "a \u{0446}\u{0456}=1",
            "a \u{0446}\u{0456}&amp;#061;1",
        ];
        yield 'parentheses in a row' => [
            '((a))',
            '(&amp;#040;a&amp;#041;)',
        ];
        yield 'parentheses without a pair' => [
            'a) ((b)',
            'a&amp;#041; &amp;#040;(b)',
        ];
        yield 'parentheses after a slash' => [
            'f(g(a/))',
            'f(g&amp;#040;a/&amp;#041;)',
        ];
        yield 'hyphens in a row' => ['a---b', 'a&amp;#045;&amp;#045;-b'];
        yield 'hyphen between spaces' => ['a - b', 'a &amp;#045; b'];
        yield 'hyphen at the end after a space' => ['a -', 'a &amp;#045;'];
        yield 'dots in a row' => ['a...', 'a&amp;#046;..'];
        yield 'products of numbers' => [
            '2x3 1.x2',
            '2&amp;#120;3 1.&amp;#120;2',
        ];
        yield 'trademark' => ['a(tm)', 'a(&amp;#116;m)'];
        yield 'Wordpress' => ['Wordpress', 'Word&amp;#112;ress'];
        yield 'percent-encoding' => ['a%2Fb%', 'a&amp;#037;2Fb%'];
        yield 'smileys' => [
            'a ;-| b :c 8O',
            'a &amp;#059;-| b &amp;#058;c &amp;#056;O',
        ];
        yield 'addresses after a word' => [
            'a https://b.org www.b.org ftp.b.org a.b@c.org',
            'a https&amp;#058;//b.org &amp;#119;ww.b.org &amp;#102;tp.b.org'
                . ' &amp;#097;.b@c.org',
        ];
        yield 'address in parentheses' => [
            '(https://b.org)',
            '(https&amp;#058;//b.org)',
        ];
        yield 'address whose scheme holds a rewritten character' => [
            'a 8O://b.org a Wordpress://b.org',
            'a &amp;#056;O&amp;#058;//b.org'
                . ' a Word&amp;#112;ress&amp;#058;//b.org',
        ];
        yield 'address whose scheme starts with that of another one' => [
            'a sftp://b.org',
            'a sftp&amp;#058;//b.org',
        ];
    }

    #[Test]
    #[DataProvider('values')]
    public function writesTheCharactersThatMeanMoreThanTextAsReferences(
        string $value,
        string $written,
    ): void {
        self::assertSame($written, ValueWriter::written($value));
    }

    /**
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function changesOfAText(): iterable
    {
        yield 'none' => [static fn(string $text): string => $text];
        yield 'escaped' => [
            static fn(string $text): string
                => htmlspecialchars($text, ENT_QUOTES),
        ];
        yield 'escaped twice' => [
            static fn(string $text): string => htmlspecialchars(
                htmlspecialchars($text, ENT_QUOTES),
                ENT_QUOTES,
            ),
        ];
        yield 'opened and saved in a visual editor' => [
            self::savedByAnEditor(...),
        ];
        yield 'opened and saved twice in a visual editor' => [
            static fn(string $text): string
                => self::savedByAnEditor(self::savedByAnEditor($text)),
        ];
        yield 'in the JSON of a block' => [
            static fn(string $text): string => str_replace(
                ['&', '<', '>', '--'],
                ['\u0026', '\u003c', '\u003e', '\u002d\u002d'],
                $text,
            ),
        ];
    }

    /**
     * @param \Closure(string): string $changed
     */
    #[Test]
    #[DataProvider('changesOfAText')]
    public function writesAValueThatTheScannerReadsAfterAChangeOfTheText(
        \Closure $changed,
    ): void {
        foreach (self::values() as [$value, ]) {
            $written = ValueWriter::written($value);

            foreach ([' /))', ' b=1 /))', ' ))'] as $end) {
                $text = $changed("((zminna source=s a={$written}{$end}");

                self::assertSame(
                    [$value],
                    array_map(
                        static fn(Tag $tag): ?string
                            => $tag->arguments()['a'] ?? null,
                        (new Scanner())->tags($text),
                    ),
                    $text,
                );
            }
        }
    }

    /**
     * the text as an editor saves the HTML that it shows:
     * a character of a reference as itself,
     * and the characters of markup as references
     */
    private static function savedByAnEditor(string $text): string
    {
        return htmlspecialchars(
            html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            ENT_NOQUOTES,
        );
    }
}
