<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\TextSink;

/**
 * the tag processor of WordPress,
 * which also tells where its current token stands in the text:
 * the bounds of a bookmark, which a subclass reads,
 * as the processor keeps the offsets of a token private.
 * it is not final, so that a test can give a bookmark of another shape
 *
 * @internal
 */
class HtmlTagProcessor extends \WP_HTML_Tag_Processor
{
    private const BOOKMARK = 'zminna-token';

    /**
     * reads the text with a line feed after it, which moves no offset:
     * WordPress before 6.7 never ends its search for the closing tag
     * of a `<script>` where the text ends in `-` or `<`
     *
     * @param string $html
     */
    public function __construct($html)
    {
        parent::__construct($html . "\n");
    }

    /**
     * the offset where the current token starts and the offset after it,
     * or null when WordPress sets no bookmark, as after the last token,
     * or keeps its bookmarks in another shape
     * than `WP_HTML_Span` with integer `start` and `length`,
     * which WordPress 6.5.0 gave it in place of `end`.
     * the read with `??` gives null, and no warning,
     * when the property is gone or private
     *
     * @return array{int, int}|null
     */
    public function tokenBounds(): ?array
    {
        if (!$this->set_bookmark(self::BOOKMARK)) {
            return null;
        }

        $bookmark = $this->bookmarks[self::BOOKMARK] ?? null;

        if (
            !$bookmark instanceof \WP_HTML_Span
            || !is_int($bookmark->start)
            || !is_int($bookmark->length)
        ) {
            return null;
        }

        return [$bookmark->start, $bookmark->start + $bookmark->length];
    }
}
