<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Tag\Domain\Writer;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;
use Polunich\Zminna\Tag\Domain\Scanner\Tokens;
use Polunich\Zminna\Tag\Domain\Writer\Writer;

final class WriterTest extends TestCase
{
    #[Test]
    public function writesASelfClosingTag(): void
    {
        self::assertSame(
            '((zminna source=shop/price id=5 format=currency'
                . ' format_currency=EUR /))',
            Writer::selfClosingTag('shop/price', [
                'id' => '5',
                'format' => 'currency',
                'format_currency' => 'EUR',
            ]),
        );
    }

    #[Test]
    public function writesAnOpeningTag(): void
    {
        self::assertSame(
            '((zminna source=post field=title))',
            Writer::openingTag('post', ['field' => 'title']),
        );
    }

    #[Test]
    public function writesATagOfASourceAlone(): void
    {
        self::assertSame('((zminna source=a /))', Writer::selfClosingTag('a', []));
        self::assertSame('((zminna source=a))', Writer::openingTag('a', []));
    }

    #[Test]
    public function writesAValueAsATagHoldsIt(): void
    {
        self::assertSame(
            '((zminna source=a b=c&amp;#039;s d&amp;#061;e /))',
            Writer::selfClosingTag('a', ['b' => 'c\'s d=e']),
        );
    }

    #[Test]
    public function partsASlashAtTheEndOfAnOpeningTagFromTheClosing(): void
    {
        $text = Writer::openingTag('a', ['b' => 'c/']);

        self::assertSame('((zminna source=a b=c/ ))', $text);
        self::assertTrue((new Scanner())->tags($text)[0]->opensFallback());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function writtenTags(): iterable
    {
        $arguments = ['id' => 'a.b-c_D', 'format' => 'my-plugin/price'];

        yield 'a self-closing tag' => [
            Writer::selfClosingTag('my-plugin/pet', $arguments),
            false,
        ];
        yield 'an opening tag' => [
            Writer::openingTag('my-plugin/pet', $arguments),
            true,
        ];
    }

    #[Test]
    #[DataProvider('writtenTags')]
    public function writesATagThatTheScannerReads(
        string $text,
        bool $opensFallback,
    ): void {
        $tags = (new Scanner())->tags($text);

        self::assertCount(1, $tags);
        self::assertSame($text, $tags[0]->text());
        self::assertSame('my-plugin/pet', $tags[0]->source());
        self::assertSame(['id' => 'a.b-c_D'], $tags[0]->arguments());
        self::assertSame('my-plugin/price', $tags[0]->format());
        self::assertSame($opensFallback, $tags[0]->opensFallback());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function openingTags(): iterable
    {
        yield 'as the writer writes one' => [
            '((zminna source=post id=5))',
            '((zminna source=post id=5 /))',
        ];
        yield 'with a slash at the end of a value' => [
            '((zminna source=post id=5/ ))',
            '((zminna source=post id=5/  /))',
        ];
        yield 'with a quote' => [
            '((zminna source=post id="5"))',
            '((zminna source=post id=&amp;#034;5&amp;#034; /))',
        ];
        yield 'with the whitespace of its author' => [
            "((zminna  id=5\u{00A0}source=post ))",
            "((zminna  id=5\u{00A0}source=post  /))",
        ];
    }

    #[Test]
    #[DataProvider('openingTags')]
    public function givesAnOpeningTagTheEndOfASelfClosingOne(
        string $openingTag,
        string $selfClosingTag,
    ): void {
        $scanner = new Scanner();
        $tag = $scanner->tags($openingTag)[0];
        $text = Writer::withSelfClosingEnd($tag);

        self::assertSame($selfClosingTag, $text);
        self::assertFalse($scanner->tags($text)[0]->opensFallback());
        self::assertSame(
            $tag->arguments(),
            $scanner->tags($text)[0]->arguments(),
        );
    }

    /**
     * each tag as its author wrote it, and as it may stand in any text
     *
     * @return iterable<string, array{string, string}>
     */
    public static function tagsOfAuthors(): iterable
    {
        foreach (['/))', '))'] as $end) {
            yield "text alone, {$end}" => [
                "((zminna  id=New&nbsp;York (US) &amp; b source=a {$end}",
                "((zminna  id=New&nbsp;York (US) &amp; b source=a {$end}",
            ];
        }

        $characters = [
            '"' => '&amp;#034;',
            "'" => '&amp;#039;',
            '`' => '&amp;#096;',
            '>' => '&amp;#062;',
            '<3' => '&amp;#060;3',
            '\d' => '&amp;#092;d',
        ];

        foreach ($characters as $character => $written) {
            yield "{$character} in a self-closing tag" => [
                "((zminna  format_p=1 format=f id=a{$character} source=a/))",
                "((zminna source=a id=a{$written} format=f format_p=1 /))",
            ];
            yield "{$character} in an opening tag" => [
                "((zminna id={$character} source=a))",
                "((zminna source=a id={$written}))",
            ];
        }
    }

    #[Test]
    #[DataProvider('tagsOfAuthors')]
    public function writesATagWithoutMarkupForAnyText(
        string $tagText,
        string $escapedText,
    ): void {
        $tag = (new Scanner())->tags($tagText)[0];

        self::assertSame($escapedText, Writer::escapedText($tag));
    }

    #[Test]
    public function writesEachClosingTagOnceAndTheShortestFirst(): void
    {
        self::assertSame(
            ['((/zminna))', '(( /zminna))', '((/zminna ))', '(( /zminna ))'],
            Writer::closingTags(),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function closingTags(): iterable
    {
        foreach (Writer::closingTags() as $closingTag) {
            yield $closingTag => [$closingTag];
        }
    }

    /**
     * a closing tag with whitespace after its start and before its end:
     * what a tag may hold there, more of it, and other kinds of it
     *
     * @return iterable<string, array{string}>
     */
    public static function textsLikeAClosingTag(): iterable
    {
        $whitespace = [
            '',
            ' ',
            '  ',
            "\t",
            "\u{00A0}",
            '&nbsp;',
            '\u0026nbsp;',
            "\u{200B}",
        ];

        foreach ($whitespace as $afterStart) {
            foreach ($whitespace as $beforeEnd) {
                $text = "(({$afterStart}/zminna{$beforeEnd}))";

                yield rawurlencode($text) => [$text];
            }
        }
    }

    #[Test]
    #[DataProvider('textsLikeAClosingTag')]
    public function writesEachClosingTagThatTheScannerReads(
        string $text,
    ): void {
        self::assertSame(
            in_array($text, Writer::closingTags(), true),
            (new Scanner())->tokens($text)->starts === [0],
        );
    }

    #[Test]
    #[DataProvider('closingTags')]
    public function writesAClosingTagThatTheScannerReadsWhole(
        string $closingTag,
    ): void {
        self::assertEquals(
            new Tokens([1], [1 + strlen($closingTag)], [null]),
            (new Scanner())->tokens(".{$closingTag}."),
        );
    }
}
