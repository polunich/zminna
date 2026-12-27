<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Scanner;

use Polunich\Zminna\Tag\Domain\Tag;

/**
 * what the scanner found at one offset of a text:
 * a tag, or a text that starts as a tag and is none, with its defect
 *
 * @internal
 */
final readonly class Token
{
    /**
     * @param int $end the offset after the tag,
     *        or the offset where the defect stands
     * @param Tag|Defect|null $found the `Tag` of a self-closing
     *        or an opening tag, null for a closing tag, or the defect
     */
    public function __construct(
        public int $end,
        public Tag|Defect|null $found,
    ) {}
}
