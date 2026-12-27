<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain;

use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * the names that a source or a formatter may have,
 * each one that a tag can hold:
 * a built-in one has a name of one part,
 * and a custom one, which a plugin or a theme registers,
 * has a name `namespace/name` of lowercase letters, digits and `-`,
 * as WordPress names its abilities
 *
 * @internal
 */
final readonly class Names
{
    /**
     * the name of a source or a formatter of a plugin or a theme,
     * anchored at the very end, where `$` would let a line feed through
     */
    private const CUSTOM = '~\A[a-z0-9-]++'
        . Grammar::SOURCE_SEPARATOR . '[a-z0-9-]++\z~';

    private Grammar $grammar;

    public function __construct()
    {
        $this->grammar = new Grammar();
    }

    /**
     * whether a source or a formatter may have the name:
     * a built-in or a custom one
     */
    public function accepts(string $name): bool
    {
        return $this->acceptsBuiltIn($name) || $this->acceptsCustom($name);
    }

    /**
     * whether a built-in source or formatter may have the name
     */
    public function acceptsBuiltIn(string $name): bool
    {
        return $this->grammar->acceptsSource($name)
            && !str_contains($name, Grammar::SOURCE_SEPARATOR);
    }

    /**
     * whether a source or a formatter that a plugin or a theme registers
     * may have the name
     */
    public function acceptsCustom(string $name): bool
    {
        return preg_match(self::CUSTOM, $name) === 1
            && $this->grammar->acceptsSource($name);
    }
}
