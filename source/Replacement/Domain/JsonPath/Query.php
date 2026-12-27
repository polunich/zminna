<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

/**
 * a JSONPath query of RFC 9535 that holds child and descendant segments
 * with names, indices and wildcards,
 * as `$.content.rendered`, `$[*].meta['note']` or `$.blocks..url`
 *
 * @internal
 */
final readonly class Query
{
    /**
     * @param list<Segment> $segments in order;
     *        a query without segments selects the root
     */
    public function __construct(public array $segments) {}

    /**
     * the names that the first segment selects among the members of the root;
     * none where the query is the root itself,
     * and where the segment selects by anything but names
     * or inside the members as well
     *
     * @return list<string>
     */
    public function rootNames(): array
    {
        $first = $this->segments[0] ?? null;

        if ($first === null || $first->isDescendant) {
            return [];
        }

        return $first->names() ?? [];
    }
}
