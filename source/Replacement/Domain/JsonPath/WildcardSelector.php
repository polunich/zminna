<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

/**
 * selects every child of an array or of an object (RFC 9535, 2.3.2)
 *
 * @internal
 */
final readonly class WildcardSelector implements Selector
{
    public function keys(array $children, bool $isArray): array
    {
        return array_keys($children);
    }
}
