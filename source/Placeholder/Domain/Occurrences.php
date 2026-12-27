<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain;

/**
 * the placeholders of a text, in the order they stand.
 * they are parallel lists, not an object for each,
 * which would take more memory in a text of many
 *
 * @internal
 */
final readonly class Occurrences
{
    /**
     * @param list<int> $starts the offset of each placeholder
     * @param list<int> $ends the offset after each placeholder
     * @param list<Placeholder> $placeholders
     */
    public function __construct(
        public array $starts = [],
        public array $ends = [],
        public array $placeholders = [],
    ) {}

    /**
     * whether each placeholder tells the tag that it took the place of
     */
    public function tellTags(): bool
    {
        foreach ($this->placeholders as $placeholder) {
            if (!$placeholder->tellsTag()) {
                return false;
            }
        }

        return true;
    }

    /**
     * the placeholders that say what they stand for
     */
    public function readable(): self
    {
        $starts = [];
        $ends = [];
        $placeholders = [];

        foreach ($this->placeholders as $i => $placeholder) {
            if ($placeholder->isReadable()) {
                $starts[] = $this->starts[$i];
                $ends[] = $this->ends[$i];
                $placeholders[] = $placeholder;
            }
        }

        return new self($starts, $ends, $placeholders);
    }
}
