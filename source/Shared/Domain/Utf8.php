<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Domain;

/**
 * the encoding of every text that is read and shown
 *
 * @internal
 */
final class Utf8
{
    public static function isValid(string $text): bool
    {
        return preg_match('//u', $text) === 1;
    }

    /**
     * the character of a code point (RFC 3629)
     *
     * @param int $codePoint one of Unicode that is no surrogate
     */
    public static function character(int $codePoint): string
    {
        return match (true) {
            $codePoint < 0x80 => chr($codePoint),
            $codePoint < 0x800 => chr(0xC0 | $codePoint >> 6)
                . self::laterByte($codePoint),
            $codePoint < 0x10000 => chr(0xE0 | $codePoint >> 12)
                . self::laterByte($codePoint >> 6)
                . self::laterByte($codePoint),
            default => chr(0xF0 | $codePoint >> 18)
                . self::laterByte($codePoint >> 12)
                . self::laterByte($codePoint >> 6)
                . self::laterByte($codePoint),
        };
    }

    /**
     * a byte after the first one of a character,
     * with the last six bits of the number
     */
    private static function laterByte(int $number): string
    {
        return chr(0x80 | $number & 0x3F);
    }
}
