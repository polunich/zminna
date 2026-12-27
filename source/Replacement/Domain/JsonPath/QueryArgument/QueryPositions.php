<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument;

use Polunich\Zminna\Replacement\Domain\JsonPath\Query;
use Polunich\Zminna\Replacement\Domain\JsonPath\Segment;

/**
 * how far queries have come at a node of their argument:
 * for each query, after how many of its segments it may stand there.
 * a position counts once, however many ways lead to it,
 * so that the time grows with the nodes and the segments
 * and not with the number of those ways
 *
 * @internal
 */
final readonly class QueryPositions
{
    /**
     * @param list<Query> $queries
     * @param array<int, non-empty-array<int, true>> $passed
     *        the counts of the segments, by the number of the query
     */
    private function __construct(
        private array $queries,
        private array $passed,
    ) {}

    /**
     * the positions at the root, where no segment is passed
     *
     * @param list<Query> $queries each has its key in the list for a number
     */
    public static function atRoot(array $queries): self
    {
        return new self(
            $queries,
            array_fill_keys(array_keys($queries), [0 => true]),
        );
    }

    /**
     * the numbers of the queries that select the node
     *
     * @return list<int>
     */
    public function selecting(): array
    {
        $numbers = [];

        foreach ($this->passed as $number => $counts) {
            if (isset($counts[count($this->queries[$number]->segments)])) {
                $numbers[] = $number;
            }
        }

        return $numbers;
    }

    /**
     * whether a query would select inside the node
     */
    public function leadInside(): bool
    {
        return $this->segments()->valid();
    }

    /**
     * the positions at each child of the node that a query leads to,
     * by its key
     *
     * @param array<int|string, mixed> $children the elements of an array,
     *        as a list, or the members of an object
     *
     * @return array<int|string, self>
     */
    public function atChildren(array $children, bool $isArray): array
    {
        $passed = [];

        foreach ($this->segments() as [$number, $count, $segment]) {
            foreach ($segment->keys($children, $isArray) as $key) {
                $passed[$key][$number][$count + 1] = true;
            }

            if (!$segment->isDescendant) {
                continue;
            }

            foreach (array_keys($children) as $key) {
                $passed[$key][$number][$count] = true;
            }
        }

        return array_map(
            fn(array $passedAtChild): self
                => new self($this->queries, $passedAtChild),
            $passed,
        );
    }

    /**
     * the segments that the queries have before them at the node,
     * each after the number of its query and its place in it
     *
     * @return \Generator<int, array{int, int, Segment}>
     */
    private function segments(): \Generator
    {
        foreach ($this->passed as $number => $counts) {
            foreach (array_keys($counts) as $count) {
                $segment = $this->queries[$number]->segments[$count] ?? null;

                if ($segment !== null) {
                    yield [$number, $count, $segment];
                }
            }
        }
    }
}
