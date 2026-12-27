<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Domain\Utf8;

final class Utf8Test extends TestCase
{
    /**
     * the first and the last code point of each length in bytes
     *
     * @return iterable<string, array{int, string}>
     */
    public static function characters(): iterable
    {
        yield 'first of one byte' => [0x00, "\x00"];
        yield 'last of one byte' => [0x7F, "\x7F"];
        yield 'first of two bytes' => [0x80, "\xC2\x80"];
        yield 'last of two bytes' => [0x7FF, "\xDF\xBF"];
        yield 'first of three bytes' => [0x800, "\xE0\xA0\x80"];
        yield 'last of three bytes' => [0xFFFF, "\xEF\xBF\xBF"];
        yield 'first of four bytes' => [0x10000, "\xF0\x90\x80\x80"];
        yield 'last of four bytes' => [0x10FFFF, "\xF4\x8F\xBF\xBF"];
    }

    #[Test]
    #[DataProvider('characters')]
    public function givesTheCharacterOfACodePoint(
        int $codePoint,
        string $character,
    ): void {
        self::assertSame($character, Utf8::character($codePoint));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function texts(): iterable
    {
        yield 'empty text' => ['', true];
        yield 'characters of several bytes' => ["a\xD1\x97\xE2\x82\xAC", true];
        yield 'character that is cut' => ["a\xD1", false];
        yield 'surrogate' => ["\xED\xA0\x80", false];
        yield 'longer form of an ASCII character' => ["\xC0\xAF", false];
    }

    #[Test]
    #[DataProvider('texts')]
    public function tellsAWellFormedText(string $text, bool $isValid): void
    {
        self::assertSame($isValid, Utf8::isValid($text));
    }
}
