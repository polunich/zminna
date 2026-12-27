<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * the references of HTML that stand in place of a character
 * without which a text is no tag `((zminna`, no shortcode,
 * no address to embed, no delimiter of a block
 * and no tag or comment of HTML. a browser shows the character
 *
 * @internal
 */
final class CharacterReferences
{
    /**
     * in hexadecimal digits, as KSES writes a bracket:
     * `do_shortcode()` turns the decimal ones back into brackets
     */
    private const REFERENCES = [
        '[' => '&#x5B;',
        ']' => '&#x5D;',
        '(' => '&#x28;',
        '/' => '&#x2F;',
        ':' => '&#x3A;',
        '-' => '&#x2D;',
        '<' => '&lt;',
        '>' => '&gt;',
    ];

    /**
     * what a value may hold that `esc_html()` leaves and that makes
     * a shortcode or a tag `((zminna`: a bracket and the name of a tag.
     * each is text alone once something else stands
     * for its first character
     */
    public const VALUE_MARKS = ['[', ']', Grammar::TAG_NAME];

    /**
     * the reference of a character that `REFERENCES` holds
     */
    public static function of(string $character): string
    {
        return self::REFERENCES[$character];
    }

    /**
     * the value, which is escaped for HTML,
     * with nothing in it that makes a shortcode or a tag `((zminna`
     */
    public static function inValue(string $html): string
    {
        return strtr($html, self::valueReferences());
    }

    /**
     * the references that a value escaped by `inValue()` holds, each once
     *
     * @return list<string>
     */
    public static function writtenIn(string $html): array
    {
        return array_values(array_filter(
            self::valueReferences(),
            static fn(string $reference): bool
                => str_contains($html, $reference),
        ));
    }

    /**
     * the plain text that code made of HTML
     * with the characters in place of the given references,
     * but for those that every such code decodes
     *
     * @param list<string> $references
     */
    public static function decoded(
        string $plainText,
        array $references,
    ): string {
        $characters = array_intersect_key(
            array_flip(self::valueReferences() + self::REFERENCES),
            array_fill_keys($references, true),
        );
        unset($characters['&lt;'], $characters['&gt;']);

        return strtr($plainText, $characters);
    }

    /**
     * each of `VALUE_MARKS` with a reference for its first character,
     * by the mark
     *
     * @return array<string, string>
     */
    private static function valueReferences(): array
    {
        $references = [];

        foreach (self::VALUE_MARKS as $mark) {
            $references[$mark] = (
                self::REFERENCES[$mark[0]]
                    ?? sprintf('&#x%02X;', ord($mark[0]))
            ) . substr($mark, 1);
        }

        return $references;
    }
}
