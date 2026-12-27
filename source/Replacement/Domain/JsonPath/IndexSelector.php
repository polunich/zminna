<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

/**
 * selects the element of an array at the index,
 * counted from the end when the index is negative (RFC 9535, 2.3.3)
 *
 * @internal
 */
final readonly class IndexSelector implements Selector
{
    public function __construct(public int $index) {}

    public function keys(array $children, bool $isArray): array
    {
        if (!$isArray) {
            return [];
        }

        $count = count($children);
        $index = $this->index < 0 ? $count + $this->index : $this->index;

        return $index >= 0 && $index < $count ? [$index] : [];
    }
}
