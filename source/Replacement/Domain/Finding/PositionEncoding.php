<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Finding;

/**
 * what the offsets of a search count, as the position encodings
 * of the Language Server Protocol 3.17 (`PositionEncodingKind`) name them:
 * bytes of UTF-8 for PHP, code units of UTF-16 for JavaScript,
 * code points for a tool that counts characters.
 * a later minor release may add a case,
 * so code that matches an encoding has a `default` arm
 *
 * @api
 */
enum PositionEncoding: string
{
    /** offsets count bytes, as `strlen()` and `substr()` of PHP do */
    case Utf8 = 'utf-8';

    /** offsets count code units of UTF-16, as a string of JavaScript does */
    case Utf16 = 'utf-16';

    /** offsets count code points of Unicode */
    case Utf32 = 'utf-32';

    /**
     * the length of the text of UTF-8 in the units that the encoding counts.
     * in a text that is not UTF-8 every byte counts as a character
     * but those from `0x80` to `0xBF`, which continue one in UTF-8
     *
     * @internal
     */
    public function length(string $text): int
    {
        return match ($this) {
            self::Utf8 => strlen($text),
            self::Utf16 => self::codePoints($text)
                + (int) preg_match_all('/[\xF0-\xF7]/', $text),
            self::Utf32 => self::codePoints($text),
        };
    }

    /**
     * the number of code points of the text:
     * its bytes but those that continue a character
     */
    private static function codePoints(string $text): int
    {
        return strlen($text) - (int) preg_match_all('/[\x80-\xBF]/', $text);
    }
}
