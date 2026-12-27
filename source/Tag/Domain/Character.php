<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain;

/**
 * a character of a value as a text holds it: as it is,
 * as a character reference of HTML, or as an escape of JSON,
 * which the delimiter of a block and the attributes for scripts hold.
 * code escapes a text that is escaped already,
 * so an ampersand reads the same however many times it is escaped
 *
 * @internal
 */
final readonly class Character
{
    /**
     * the characters between the ampersand of a character reference
     * and the semicolon that ends it
     */
    private const REFERENCE_CHARACTERS = '#0123456789'
        . 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    /**
     * an escape of JSON: a character by its code,
     * or two halves of one outside the first plane of Unicode
     */
    private const JSON_ESCAPE = '/\G(?:\\\\u[Dd][89ABab][0-9A-Fa-f]{2}'
        . '\\\\u[Dd][C-Fc-f][0-9A-Fa-f]{2}|\\\\u[0-9A-Fa-f]{4})/';

    /**
     * the characters outside ASCII that `wptexturize` writes as references
     * in place of quotes, hyphens, dots, `x` and `(tm)`:
     * punctuation, a multiplication sign and a trademark sign
     */
    private const TYPOGRAPHY = '/\A(?=[^\x00-\x7F])[\p{P}\x{D7}\x{2122}]/u';

    /**
     * the characters before which a backslash may be an escape
     * that code left, as `wp_slash()` and JSON write one, or stand for itself
     */
    private const ESCAPED_CHARACTERS = '"\'/\\';

    /**
     * the spaces of a tag beside the plain one: a no-break space,
     * which editors write, and a zero-width space
     */
    private const SPACES = ["\u{00A0}", "\u{200B}"];

    /**
     * the first bytes of a reference, of an escape of JSON and of `SPACES`:
     * a byte that is none of these stands for itself
     */
    public const FORM_STARTS = "&\\\xC2\xE2";

    /**
     * @param string|null $text the character, a plain space for any space,
     *        or a byte of one outside ASCII; null where the text
     *        does not tell which character its author wrote
     * @param int $end the offset after it
     */
    private function __construct(
        public ?string $text,
        public int $end,
    ) {}

    /**
     * the character that starts at the offset, which is inside the text
     */
    public static function at(string $text, int $offset): self
    {
        foreach (self::SPACES as $space) {
            if (substr($text, $offset, strlen($space)) === $space) {
                return new self(Grammar::SPACE, $offset + strlen($space));
            }
        }

        $character = $text[$offset] === '\\'
            ? self::afterBackslash($text, $offset)
            : new self($text[$offset], $offset + 1);

        return $character->text === '&'
            ? self::ofReference($text, $character->end)
            : $character;
    }

    /**
     * a character of ASCII as a reference whose ampersand is escaped,
     * so that a visual editor, which writes the character itself
     * in place of a reference, leaves the reference.
     * the number has three digits, as KSES writes one:
     * `do_shortcode()` turns `&#91;` into the bracket, and `&#091;` not
     */
    public static function reference(string $character): string
    {
        return sprintf('&amp;#%03d;', ord($character));
    }

    /**
     * the character of an escape of JSON, or the backslash itself;
     * the text of the latter is null before one of `ESCAPED_CHARACTERS`
     */
    private static function afterBackslash(string $text, int $offset): self
    {
        if (preg_match(self::JSON_ESCAPE, $text, $match, 0, $offset) === 1) {
            $character = json_decode("\"{$match[0]}\"");

            return self::of(
                is_string($character) ? $character : null,
                $offset + strlen($match[0]),
            );
        }

        $next = $text[$offset + 1] ?? '';

        if ($next === '&') {
            $next = self::ofReference($text, $offset + 2)->text;
        }

        $isEscape = $next !== null
            && $next !== ''
            && str_contains(self::ESCAPED_CHARACTERS, $next);

        return new self($isEscape ? null : '\\', $offset + 1);
    }

    /**
     * the character whose reference has its ampersand before the offset,
     * or the ampersand where none follows
     */
    private static function ofReference(string $text, int $offset): self
    {
        while (true) {
            $length = strspn($text, self::REFERENCE_CHARACTERS, $offset);

            if (substr($text, $offset + $length, 1) !== ';') {
                return new self('&', $offset);
            }

            $reference = '&' . substr($text, $offset, $length + 1);
            $character = html_entity_decode(
                $reference,
                ENT_QUOTES | ENT_HTML5,
                'UTF-8',
            );

            // HTML knows no such character
            if ($character === $reference) {
                return new self('&', $offset);
            }

            $offset += $length + 1;

            if ($character !== '&') {
                return self::of(
                    preg_match(self::TYPOGRAPHY, $character) === 1
                        ? null
                        : $character,
                    $offset,
                );
            }
        }
    }

    private static function of(?string $character, int $end): self
    {
        return new self(
            in_array($character, self::SPACES, true)
                ? Grammar::SPACE
                : $character,
            $end,
        );
    }
}
