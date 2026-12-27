<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument;

/**
 * a value along with its location in the argument of the queries
 * (RFC 9535, 1.1), and the queries that select it
 * or a value that holds it
 *
 * @internal
 */
final readonly class Node
{
    /**
     * @param array<int, non-empty-list<int>> $queriesByDepth
     *        the numbers of the queries that select a value
     *        on the way from the root to the node,
     *        by the count of the keys that lead to that value,
     *        from the root on
     */
    public function __construct(
        public Location $location,
        public mixed $value,
        public array $queriesByDepth = [],
    ) {}
}
