<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain;

/**
 * what takes the place of a placeholder
 *
 * @internal
 */
enum MeaningKind
{
    /** the value of its tag */
    case Value;

    /** nothing, as in place of a tag whose fallback shows */
    case Nothing;

    /**
     * the value of its tag, which hides the text after it
     * up to the `FallbackEnd` that matches it, or nothing, and that text shows:
     * nobody has read yet whether the tag has a value
     */
    case FallbackStart;

    /** nothing, as the end of the text that a `FallbackStart` starts */
    case FallbackEnd;

    /**
     * nobody knows: the placeholder is cut, has its letters in another case,
     * or the site did not sign it
     */
    case Unreadable;
}
