<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Trimming;

/**
 * how WordPress trims a text to a number of words
 *
 * @internal
 */
interface WordTrimming
{
    /**
     * whether WordPress counts characters, not words
     */
    public function countsCharacters(): bool;

    /**
     * the text as WordPress reduces it before it counts characters,
     * without tags, each run of whitespace a space, and none at the ends,
     * in the part that a trim to the number of characters keeps
     * and the part that it drops;
     * null where the trim drops nothing or the text is not well-formed UTF-8
     */
    public function cutText(string $text, int $characterCount): ?CutText;
}
