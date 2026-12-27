<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Replacer\HtmlEscaper;
use Polunich\Zminna\Replacement\Domain\Replacer\CharacterReferences;

/**
 * escapes through `esc_html()`,
 * and for a string of JSON through `json_encode()`
 * with the characters that end or begin markup as escapes of JSON,
 * which leaves nothing of the string for HTML to escape
 *
 * @internal
 */
final readonly class WordPressHtmlEscaper implements HtmlEscaper
{
    private const JSON_FLAGS = JSON_HEX_TAG
        | JSON_HEX_AMP
        | JSON_HEX_APOS
        | JSON_HEX_QUOT
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_THROW_ON_ERROR;

    public function escaped(string $value): string
    {
        return CharacterReferences::inValue(esc_html($value));
    }

    /**
     * `serialize_block_attributes()` of WordPress 6.5 breaks the JSON
     * of a string that ends in a backslash, so it does not serve here
     */
    public function escapedInBlockDelimiter(string $value): string
    {
        // as `serialize_block_attributes()` writes it
        return str_replace(
            '--',
            '\u002d\u002d',
            self::jsonString($this->escaped($value)),
        );
    }

    public function escapedInInteractivityContext(string $value): string
    {
        return self::jsonString($value);
    }

    /**
     * the text in a string of JSON, without the quotes of the string,
     * with nothing in it that makes a shortcode or a tag of a text
     */
    private static function jsonString(string $text): string
    {
        $escapes = [];

        foreach (CharacterReferences::VALUE_MARKS as $mark) {
            $escapes[$mark] = sprintf('\u%04x', ord($mark[0]))
                . substr($mark, 1);
        }

        return strtr(
            substr(json_encode($text, self::JSON_FLAGS), 1, -1),
            $escapes,
        );
    }
}
