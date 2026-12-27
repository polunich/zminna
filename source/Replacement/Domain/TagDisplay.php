<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain;

/**
 * what a text shows in place of its tags
 *
 * @internal
 */
enum TagDisplay
{
    /** the tags, as their authors wrote them */
    case Tags;

    /** the value of each tag, or its fallback */
    case Values;

    /**
     * the tags or the values, as the text around it shows:
     * until that is known, its placeholders can give either
     */
    case Undecided;
}
