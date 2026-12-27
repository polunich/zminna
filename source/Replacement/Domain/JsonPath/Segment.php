<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

/**
 * a segment of a query (RFC 9535, 2.5), which selects among the children
 * of a node; a descendant segment selects among those
 * of every node inside it as well
 *
 * @internal
 */
final readonly class Segment
{
    /**
     * @param non-empty-list<Selector> $selectors
     */
    private function __construct(
        private array $selectors,
        public bool $isDescendant,
    ) {}

    /**
     * the segment `[...]`
     *
     * @param non-empty-list<Selector> $selectors
     */
    public static function child(array $selectors): self
    {
        return new self($selectors, isDescendant: false);
    }

    /**
     * the segment `..[...]`
     *
     * @param non-empty-list<Selector> $selectors
     */
    public static function descendant(array $selectors): self
    {
        return new self($selectors, isDescendant: true);
    }

    /**
     * the keys of the children that the selectors of the segment select,
     * a key once for each selector that selects its child
     *
     * @param array<int|string, mixed> $children the elements of an array,
     *        as a list, or the members of an object
     *
     * @return list<int|string>
     */
    public function keys(array $children, bool $isArray): array
    {
        $keys = [];

        foreach ($this->selectors as $selector) {
            array_push($keys, ...$selector->keys($children, $isArray));
        }

        return $keys;
    }

    /**
     * the names that the segment selects,
     * or null where one of its selectors selects by anything but a name
     *
     * @return non-empty-list<string>|null
     */
    public function names(): ?array
    {
        $names = [];

        foreach ($this->selectors as $selector) {
            if (!$selector instanceof NameSelector) {
                return null;
            }

            $names[] = $selector->name;
        }

        return $names;
    }
}
