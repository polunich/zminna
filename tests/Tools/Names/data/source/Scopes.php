<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Data;

use Polunich\Zminna\Tests\Tools\Names\Data\Named\Platform;

/**
 * @phpstan-type Local Platform
 */
final class Scopes
{
    /**
     * @param Platform $promoted
     */
    public function __construct(
        /** @var Platform|null */
        public ?object $promoted = null,
    ) {}

    /**
     * @template T of object
     * @param T $value
     * @return T
     */
    public function same(object $value): object
    {
        $inner = function (object $value): object {
            /** @var Platform $value */
            return $value;
        };

        return $inner($value);
    }

    /** @param Local $value */
    public function local(array $value): void {}
}

enum Kind
{
    /** @see Platform */
    case One;

    /** @var Platform */
    public const PLATFORM = null;
}

/** @return Platform */
function scoped(): object
{
    return new \stdClass();
}

/** @var Platform $global */
$global = scoped();
