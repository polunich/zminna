<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Scanner;

use Polunich\Zminna\Tag\Domain\Tag;

/**
 * the tags of a text, in the order they stand,
 * and the texts that start as a tag and are none, each with its defect.
 * they are parallel lists, not an object for each,
 * which would take more memory in a long text
 *
 * @internal
 */
final readonly class Tokens
{
    /**
     * what each tag is, as its `Tag` tells (`TagKind::fromTag()`)
     *
     * @var list<TagKind>
     */
    public array $kinds;

    /**
     * @param list<int> $starts the offset of each tag
     * @param list<int> $ends the offset after each tag
     * @param list<Tag|null> $tags the `Tag` of each tag, null for a closing tag
     * @param list<int> $defectStarts the offset of each text
     *        that starts as a tag and is none
     * @param list<int> $defectEnds the offset where its defect stands,
     *        after the part of the text that the grammar accepts
     * @param list<Defect> $defects the defect of each
     */
    public function __construct(
        public array $starts = [],
        public array $ends = [],
        public array $tags = [],
        public array $defectStarts = [],
        public array $defectEnds = [],
        public array $defects = [],
    ) {
        $this->kinds = array_map(TagKind::fromTag(...), $tags);
    }

    /**
     * how many bytes the tag takes
     */
    public function length(int $tagIndex): int
    {
        return $this->ends[$tagIndex] - $this->starts[$tagIndex];
    }
}
