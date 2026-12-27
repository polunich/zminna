<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\Finding;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;

final class PositionEncodingTest extends TestCase
{
    /**
     * each text with its length in bytes, in code units of UTF-16
     * and in code points
     *
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function texts(): iterable
    {
        yield 'ASCII' => ['price: ', 7, 7, 7];
        yield 'Cyrillic' => ["\u{0446}\u{0456}\u{043D}\u{0430}: ", 10, 6, 6];
        yield 'outside the basic plane' => ["\u{1F431}!", 5, 3, 2];
        yield 'a byte that starts no character' => ["\xFFa", 2, 2, 2];
        yield 'a byte that continues no character' => ["\x80a", 2, 1, 1];
    }

    #[Test]
    #[DataProvider('texts')]
    public function countsTheUnitsOfEachEncoding(
        string $text,
        int $bytes,
        int $codeUnits,
        int $codePoints,
    ): void {
        self::assertSame(
            [$bytes, $codeUnits, $codePoints],
            [
                PositionEncoding::Utf8->length($text),
                PositionEncoding::Utf16->length($text),
                PositionEncoding::Utf32->length($text),
            ],
        );
    }
}
