<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Writer;

use Polunich\Zminna\Tag\Domain\Character;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * writes the value of an argument so that the scanner reads the same value,
 * also after WordPress went over the text:
 * a character that would end the value or that a filter rewrites
 * is written as a reference (`Character::reference()`)
 *
 * @internal
 */
final class ValueWriter
{
    /**
     * the characters that may need another form than their own.
     * of a sequence that a filter rewrites, one character is enough
     */
    private const SPECIAL_CHARACTERS = <<<'PATTERN'
        ~
        # references, quotes, markup, shortcodes and escapes
        [&'"`<>[\]\\()]
        # typography: `wptexturize()`
        | -(?=-) | (?<=\x20)-(?=\x20|\z) | \.(?=\.\.)
        | (?<=[\d.,])x(?=\d) | (?<=\()t(?=m\))
        # the spelling of the name: `capital_P_dangit()`
        | (?<=Word)p(?=ress)
        # bytes in percent-encoding: `sanitize_text_field()`
        | %(?=[0-9A-Fa-f]{2})
        # smileys: `convert_smilies()`
        | (?<=\x20)[:;](?=\S) | (?<=\x20)8(?=[-O)])
        # addresses without a scheme: `make_clickable()`
        | (?<=\x20)(?i:w(?=ww\.)|f(?=tp\.))
        | (?<=\x20)[\w.+-](?=[\w.+-]*+@)
        ~x
        PATTERN;

    /**
     * the `:` after the scheme of an address,
     * a word of up to 20 characters, as `make_clickable()` finds it.
     * the characters of the word may need another form of their own,
     * so the search runs over the value that already has them
     */
    private const SCHEME_END = '~(?<=\W)\w{1,20}+\K:(?=//)~';

    /**
     * a `=` that would end the value, with the word before it.
     * a word that holds a reference starts no argument
     */
    private const ARGUMENT_START
        = '/(?<=\x20)(' . Grammar::ARGUMENT_WORD_CHARACTERS . '++)=/u';

    /**
     * the value, which is one that the grammar accepts, as a tag holds it
     */
    public static function written(string $value): string
    {
        $paired = self::pairedParentheses($value);
        $written = (string) preg_replace_callback(
            self::SPECIAL_CHARACTERS,
            static fn(array $match): string
                => self::writtenCharacter($match[0][0], $match[0][1], $paired),
            $value,
            flags: PREG_OFFSET_CAPTURE,
        );
        $written = (string) preg_replace(
            self::SCHEME_END,
            Character::reference(':'),
            $written,
        );

        return (string) preg_replace(
            self::ARGUMENT_START,
            '$1' . Character::reference(Grammar::EQUALS_SIGN),
            $written,
        );
    }

    /**
     * the special character at the offset as a tag holds it
     *
     * @param array<int, true> $paired those of `pairedParentheses()`
     */
    private static function writtenCharacter(
        string $character,
        int $offset,
        array $paired,
    ): string {
        if ($character === '&') {
            return '&amp;';
        }

        if (isset($paired[$offset])) {
            return $character;
        }

        return Character::reference($character);
    }

    /**
     * the offsets of the parentheses that are written as they are, as keys.
     * a pair is written so as a whole, since the scanner counts them,
     * but not where it starts right after a `(` written so,
     * as `((` starts a tag, or ends right after `/`, as `/))` ends one
     *
     * @return array<int, true>
     */
    private static function pairedParentheses(string $value): array
    {
        $paired = [];

        foreach (self::parenthesesPairs($value) as $start => $end) {
            $isAfterStart = $start > 0
                && $value[$start - 1] === '('
                && isset($paired[$start - 1]);

            if (!$isAfterStart && $value[$end - 1] !== Grammar::CLOSING_MARK) {
                $paired[$start] = true;
                $paired[$end] = true;
            }
        }

        return $paired;
    }

    /**
     * the offset of each `)` that closes a `(`, by that of the `(`,
     * in the order of the latter
     *
     * @return array<int, int>
     */
    private static function parenthesesPairs(string $value): array
    {
        $starts = [];
        $pairs = [];
        $offset = strcspn($value, '()');

        while ($offset < strlen($value)) {
            if ($value[$offset] === '(') {
                $starts[] = $offset;
            } elseif ($starts !== []) {
                $pairs[array_pop($starts)] = $offset;
            }

            $offset += 1 + strcspn($value, '()', $offset + 1);
        }

        ksort($pairs);

        return $pairs;
    }
}
