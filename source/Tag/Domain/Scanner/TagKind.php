<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Scanner;

use Polunich\Zminna\Tag\Domain\Tag;

/**
 * what a tag of a text is: a self-closing tag,
 * an opening tag, which opens a fallback, or a closing tag, which closes it
 *
 * @internal
 */
enum TagKind
{
    case SelfClosingTag;
    case OpeningTag;
    case ClosingTag;

    /**
     * what the tag of the `Tag` is: null stands for a closing tag
     */
    public static function fromTag(?Tag $tag): self
    {
        return match (true) {
            $tag === null => self::ClosingTag,
            $tag->opensFallback() => self::OpeningTag,
            default => self::SelfClosingTag,
        };
    }
}
