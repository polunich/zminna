<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument;

use Polunich\Zminna\Replacement\Domain\JsonPath\Query;

/**
 * a value as JSON holds it, in which queries select values (RFC 9535):
 * a list is an array, and any other array and a `stdClass` are objects,
 * as `wp_json_encode()` encodes them
 * and as the REST API of WordPress takes a `stdClass` for an object.
 * a string, a number, a boolean and null have no children.
 * any other value is opaque: no query selects inside it
 *
 * @internal
 */
final readonly class QueryArgument
{
    public function __construct(public mixed $value) {}

    /**
     * every string of the values that the queries select,
     * and every value whose strings are not read (`isOpaque()`,
     * and an array or a `stdClass` where it stands inside itself,
     * whose strings would never end),
     * where a query selects it, a value that holds it or a value inside it.
     * each comes once, in order, with the queries that select it
     * or a value that holds it, by their places among the given ones, from 0
     *
     * @return \Generator<int, Node>
     */
    public function leaves(Query ...$queries): \Generator
    {
        yield from self::leavesIn(
            new Node(new Location(), $this->value),
            QueryPositions::atRoot(array_values($queries)),
            $this->value instanceof \stdClass
                ? self::objectIdentity($this->value)
                : null,
            [],
        );
    }

    /**
     * the value with each text in place of the node at its location:
     * an array that changes is a copy, and a `stdClass` a clone,
     * so that the given value stays as it is,
     * also where one of its members is a reference of PHP.
     * each of them is copied once for all its texts,
     * so that the time stays linear in the number of the texts
     *
     * @param list<array{Location, string}> $texts
     *
     * @throws \LogicException when a location leads through a value
     *         without children, as no location that `leaves()` gives does
     */
    public function withTexts(array $texts): self
    {
        if ($texts === []) {
            return $this;
        }

        return new self(self::replaced($this->value, array_map(
            static fn(array $text): array => [$text[0]->keys, $text[1]],
            $texts,
        )));
    }

    /**
     * every string of the value, each with its location, in order
     *
     * @return \Generator<int, array{Location, string}>
     */
    public function strings(): \Generator
    {
        foreach ($this->stringsAndUnreadValues() as [$location, $value]) {
            if (is_string($value)) {
                yield [$location, $value];
            }
        }
    }

    /**
     * every string of the value, and every part of it
     * whose strings are not read (`leaves()`), each with its location, in order
     *
     * @return \Generator<int, array{Location, mixed}>
     */
    public function stringsAndUnreadValues(): \Generator
    {
        foreach ($this->leaves(new Query([])) as $leaf) {
            yield [$leaf->location, $leaf->value];
        }
    }

    public static function isOpaque(mixed $value): bool
    {
        return !is_array($value)
            && !$value instanceof \stdClass
            && !is_scalar($value)
            && $value !== null;
    }

    /**
     * the leaves of the node, in order.
     * a node that no query selects leads
     * only to the members that a query leads to
     *
     * @param string|null $identity what tells the value of the node
     *        from every other one, where the value may hold itself
     * @param array<string, true> $holders the arrays and the objects
     *        that hold the value, each by its identity
     *
     * @return \Generator<int, Node>
     */
    private static function leavesIn(
        Node $node,
        QueryPositions $positions,
        ?string $identity,
        array $holders,
    ): \Generator {
        $node = self::withQueries($node, $positions->selecting());
        $value = $node->value;
        $isSelected = $node->queriesByDepth !== [];

        if (is_string($value)) {
            if ($isSelected) {
                yield $node;
            }

            return;
        }

        $isUnread = self::isOpaque($value)
            || ($identity !== null && isset($holders[$identity]));

        if ($isUnread) {
            if ($isSelected || $positions->leadInside()) {
                yield $node;
            }

            return;
        }

        if ($identity !== null) {
            $holders[$identity] = true;
        }

        [$isArray, $members] = self::children($value) ?? [true, []];
        $positionsByKey = $positions->atChildren($members, $isArray);
        $reached = $isSelected
            ? $members
            : array_intersect_key($members, $positionsByKey);
        $noPositions = QueryPositions::atRoot([]);

        foreach ($reached as $key => $member) {
            yield from self::leavesIn(
                new Node(
                    self::childLocation($node->location, $isArray, $key),
                    $member,
                    $node->queriesByDepth,
                ),
                $positionsByKey[$key] ?? $noPositions,
                self::identity($members, $key),
                $holders,
            );
        }
    }

    /**
     * the node with the queries that select it
     * after those that select a value that holds it
     *
     * @param list<int> $queries
     */
    private static function withQueries(Node $node, array $queries): Node
    {
        if ($queries === []) {
            return $node;
        }

        return new Node(
            $node->location,
            $node->value,
            $node->queriesByDepth
                + [count($node->location->keys) => $queries],
        );
    }

    /**
     * the location of the child under the key:
     * a name such as `7` is an integer key to PHP, and still a name in JSON
     */
    private static function childLocation(
        Location $parent,
        bool $isArray,
        int|string $key,
    ): Location {
        return $isArray
            ? $parent->element((int) $key)
            : $parent->member((string) $key);
    }

    /**
     * what tells the array or the object under the key from every other one,
     * or null for a member that cannot hold itself: a value without children,
     * and an array that is no reference of PHP, since PHP copies such an array
     * into whatever holds it
     *
     * @param array<int|string, mixed> $members
     */
    private static function identity(array $members, int|string $key): ?string
    {
        $member = $members[$key];

        if ($member instanceof \stdClass) {
            return self::objectIdentity($member);
        }

        if (!is_array($member)) {
            return null;
        }

        $reference = \ReflectionReference::fromArrayElement($members, $key);

        return $reference === null ? null : 'reference ' . $reference->getId();
    }

    private static function objectIdentity(\stdClass $object): string
    {
        return 'object ' . spl_object_id($object);
    }

    /**
     * whether the value is an array, and its elements or members;
     * null for a value without children
     *
     * @return array{bool, array<int|string, mixed>}|null
     */
    private static function children(mixed $value): ?array
    {
        if (is_array($value)) {
            return [array_is_list($value), $value];
        }

        return $value instanceof \stdClass
            ? [false, get_object_vars($value)]
            : null;
    }

    /**
     * the value with each text in place of the node that its keys lead to
     *
     * @param list<array{list<int|string>, string}> $texts
     */
    private static function replaced(mixed $value, array $texts): mixed
    {
        $textsByKey = [];

        foreach ($texts as [$keys, $text]) {
            if ($keys === []) {
                return $text;
            }

            $key = array_shift($keys);
            $textsByKey[$key][] = [$keys, $text];
        }

        $children = self::children($value);

        if ($children === null) {
            throw new \LogicException(
                'a location leads through a value without children.',
            );
        }

        [, $members] = $children;
        $replaced = [];

        foreach ($members as $key => $member) {
            $replaced[$key] = isset($textsByKey[$key])
                ? self::replaced($member, $textsByKey[$key])
                : $member;
        }

        return $value instanceof \stdClass
            ? self::cloneWith($value, $replaced)
            : $replaced;
    }

    /**
     * a clone of the object with the members in place of its own.
     * a clone keeps the references among its members,
     * and an assignment writes through a reference,
     * so each member is unset before it is set: every one of them,
     * since a member that is set again takes the last place among them
     *
     * @param array<int|string, mixed> $members
     */
    private static function cloneWith(
        \stdClass $object,
        array $members,
    ): \stdClass {
        $clone = clone($object);

        foreach ($members as $name => $member) {
            unset($clone->{$name});
            $clone->{$name} = $member;
        }

        return $clone;
    }
}
