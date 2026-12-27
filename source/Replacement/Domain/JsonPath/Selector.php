<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

/**
 * a selector of a segment of a query (RFC 9535, 2.3):
 * it selects children of an array or of an object
 *
 * @internal
 */
interface Selector
{
    /**
     * the keys of the children that the selector selects,
     * in the order of RFC 9535
     *
     * @param array<int|string, mixed> $children the elements of an array,
     *        as a list, or the members of an object
     *
     * @return list<int|string>
     */
    public function keys(array $children, bool $isArray): array;
}
