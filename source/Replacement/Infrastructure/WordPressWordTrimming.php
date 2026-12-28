<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Trimming\CutText;
use Polunich\Zminna\Replacement\Application\Trimming\WordTrimming;

/**
 * tells whether texts are trimmed by characters,
 * and reduces and cuts a text by them,
 * as `wp_trim_words()` does (`wp-includes/formatting.php`),
 * which offers neither by itself
 *
 * @internal
 */
final readonly class WordPressWordTrimming implements WordTrimming
{
    /**
     * in a locale whose words WordPress counts as characters,
     * on a site whose charset is UTF-8
     */
    public function countsCharacters(): bool
    {
        $charset = get_option('blog_charset');

        return str_starts_with(wp_get_word_count_type(), 'characters')
            && is_string($charset)
            && preg_match('/^utf\-?8$/i', $charset) === 1;
    }

    /**
     * cuts as `wp_trim_words()` does where it counts characters:
     * it takes one character more than the number and drops the last,
     * so that a number below zero cuts as it does there
     */
    public function cutText(string $text, int $characterCount): ?CutText
    {
        $reduced = trim(
            (string) preg_replace(
                '/[\n\r\t ]+/',
                ' ',
                wp_strip_all_tags($text),
            ),
            ' ',
        );

        if (preg_match_all('/./u', $reduced, $matches) === false) {
            return null;
        }

        $characters = $matches[0];

        if (count($characters) <= $characterCount) {
            return null;
        }

        $kept = array_slice($characters, 0, $characterCount + 1);
        array_pop($kept);

        return new CutText(
            implode('', $kept),
            implode('', array_slice($characters, count($kept))),
        );
    }
}
