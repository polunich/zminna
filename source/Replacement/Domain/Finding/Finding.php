<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Finding;

use Polunich\Zminna\Tag\Domain\Scanner\Defect;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * a tag that a search found in a text,
 * or a text that starts as one and is none,
 * with its bounds and what the page does with it
 *
 * @api
 */
final readonly class Finding
{
    /**
     * @internal
     */
    public function __construct(
        private FindingKind $kind,
        private int $start,
        private int $end,
        private ?Tag $tag = null,
        private ?Defect $defect = null,
        private ?int $matchingTagIndex = null,
        private ?KeptReason $keptReason = null,
    ) {}

    public function kind(): FindingKind
    {
        return $this->kind;
    }

    /**
     * the offset of the first character, in the encoding of the search
     */
    public function start(): int
    {
        return $this->start;
    }

    /**
     * the offset after the last character, in the encoding of the search,
     * as the end of a range of the Language Server Protocol.
     * for a defect, the offset where it stands,
     * after the part that the grammar accepts
     */
    public function end(): int
    {
        return $this->end;
    }

    /**
     * the `Tag` of a self-closing or an opening tag;
     * null for a closing tag, which carries no arguments, and for a defect
     */
    public function tag(): ?Tag
    {
        return $this->tag;
    }

    /**
     * why a text that starts as a tag is none; null for a tag
     */
    public function defect(): ?Defect
    {
        return $this->defect;
    }

    /**
     * the index among the findings of the closing tag of an opening tag,
     * or of the opening tag of a closing tag,
     * whose fallback stands between them;
     * null for a tag without a matching one, a self-closing tag and a defect
     */
    public function matchingTagIndex(): ?int
    {
        return $this->matchingTagIndex;
    }

    /**
     * why the page shows the tag as written;
     * null for a tag that the page replaces,
     * and for a defect, for which `defect()` says why
     */
    public function keptReason(): ?KeptReason
    {
        return $this->keptReason;
    }
}
