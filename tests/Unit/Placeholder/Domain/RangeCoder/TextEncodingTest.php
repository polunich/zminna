<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain\RangeCoder;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeBounds;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeDecoder;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeEncoder;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\TextEncoding;

final class TextEncodingTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function texts(): iterable
    {
        yield 'no character' => [''];
        yield 'each character of ASCII' => [implode('', range(' ', '~'))];
        yield 'letters of one window' => ["\u{043A}\u{0438}\u{0457}\u{0432}"];
        yield 'the first and the last character of two bytes' => [
            "\u{0080}\u{07FF}",
        ];
        yield 'the first and the last character of three bytes' => [
            "\u{0800}\u{FFFF}",
        ];
        yield 'the first and the last character of four bytes' => [
            "\u{10000}\u{10FFFF}",
        ];
        yield 'the ends of the range of ideographs and Hangul' => [
            "\u{33FF}\u{3400}\u{D7FF}\u{E000}",
        ];
        yield 'a window again after characters of other kinds' => [
            "\u{0446}a\u{6771} \u{0446}\u{00E9}\u{0446}",
        ];
        yield 'a long text' => [str_repeat("a\u{0446}\u{6771} ", 2_000)];
    }

    #[Test]
    #[DataProvider('texts')]
    public function readsTheTextThatItWrote(string $text): void
    {
        self::assertSame([$text, 'end'], self::read(self::written($text)));
    }

    #[Test]
    public function refusesAControlCharacter(): void
    {
        $this->expectException(\DomainException::class);

        (new TextEncoding(new RangeBounds(60)))
            ->encode("a\nb", new RangeEncoder(new RangeBounds(60)));
    }

    /**
     * the text and another one after it,
     * which is read only where the first one ends where it should
     */
    private static function written(string $text): RangeDecoder
    {
        $encoding = new TextEncoding(new RangeBounds(60));
        $encoder = new RangeEncoder(new RangeBounds(60));
        $encoding->encode($text, $encoder);
        $encoding->encode('end', $encoder);

        return new RangeDecoder($encoder->finalize(), new RangeBounds(60));
    }

    /**
     * @return array{string, string}
     */
    private static function read(RangeDecoder $decoder): array
    {
        $encoding = new TextEncoding(new RangeBounds(60));

        return [$encoding->decode($decoder), $encoding->decode($decoder)];
    }
}
