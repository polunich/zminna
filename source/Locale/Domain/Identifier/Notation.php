<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain\Identifier;

/**
 * how a standard writes the identifier of a locale as a text, and reads it
 *
 * @internal
 */
interface Notation
{
    /**
     * the subtags that the text names,
     * or null for a text that the standard cannot read as a locale
     */
    public function subtagsOf(string $text): ?Subtags;

    /**
     * the text of the standard for the subtags
     */
    public function textOf(Subtags $subtags): string;
}
