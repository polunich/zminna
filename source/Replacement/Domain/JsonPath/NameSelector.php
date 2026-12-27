<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath;

/**
 * selects the member of an object that has the name (RFC 9535, 2.3.1)
 *
 * @internal
 */
final readonly class NameSelector implements Selector
{
    public function __construct(public string $name) {}

    public function keys(array $children, bool $isArray): array
    {
        return !$isArray && array_key_exists($this->name, $children)
            ? [$this->name]
            : [];
    }
}
