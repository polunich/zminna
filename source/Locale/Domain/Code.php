<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * the code of a locale, such as `de_DE`, `pt_BR` or `sr_Latn`:
 * the text by which WordPress, a plugin and ICU name a locale.
 * `_` and `-` join its parts alike, and its letters may be of either case,
 * but one code has one text:
 * `_` between the parts and the first part in lower case;
 * a later part of two letters in upper case
 * and one of four letters with a capital first letter,
 * as RFC 5646 (2.1.1) formats a region and a script;
 * any other part in lower case
 *
 * @internal
 */
final readonly class Code
{
    /**
     * the texts that are a code, in a pattern that PCRE and ECMAScript
     * read alike: a part of letters, then parts of letters and digits,
     * each after `_` or `-`
     */
    public const PATTERN = '^[A-Za-z]+(?:[_-][A-Za-z0-9]+)*$';

    /**
     * the code of the locale that WordPress is written in,
     * which it shows a request in where it holds no translation
     */
    public const DEFAULT = 'en_US';

    /** the letters of a part that is written in upper case */
    private const REGION_LETTERS = 2;

    /** the letters of a part that is written with a capital first letter */
    private const SCRIPT_LETTERS = 4;

    private function __construct(private string $text) {}

    /**
     * @throws \InvalidArgumentException when the text is no locale code
     */
    public static function from(string $text): self
    {
        $code = self::tryFrom($text);

        if ($code === null) {
            throw new \InvalidArgumentException(sprintf(
                'the text %s is no locale code. a locale code is letters, then parts of letters and digits after "_" or "-", such as "de_DE".',
                json_encode($text, MessageValue::FLAGS),
            ));
        }

        return $code;
    }

    /**
     * the code that the text is, or null for a value that is no text
     * and for a text that is no locale code
     */
    public static function tryFrom(mixed $text): ?self
    {
        // `D` keeps `$` from matching before a last line break
        if (
            !is_string($text)
            || preg_match('/' . self::PATTERN . '/D', $text) !== 1
        ) {
            return null;
        }

        $parts = explode('_', strtolower(strtr($text, '-', '_')));
        $language = array_shift($parts);

        return new self(implode(
            '_',
            [$language, ...array_map(self::cased(...), $parts)],
        ));
    }

    /**
     * the code in its one text, such as `pt_BR`
     */
    public function text(): string
    {
        return $this->text;
    }

    public function equals(self $other): bool
    {
        return $this->text === $other->text;
    }

    /**
     * the locale of the code in a request,
     * given the locale that WordPress determined for it:
     * that locale where it has this code,
     * otherwise one that WordPress did not load
     */
    public function localeGiven(Locale $coreLocale): Locale
    {
        return $this->text === $coreLocale->code()
            ? $coreLocale
            : new Locale($this->text, isLoadedByWordPress: false);
    }

    /**
     * a part after the first one, given in lower case, in its case
     */
    private static function cased(string $part): string
    {
        if (strpbrk($part, '0123456789') !== false) {
            return $part;
        }

        return match (strlen($part)) {
            self::REGION_LETTERS => strtoupper($part),
            self::SCRIPT_LETTERS => ucfirst($part),
            default => $part,
        };
    }
}
