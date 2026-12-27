<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\PublicApi\Data\Markers;

/**
 * @api
 */
final class Marked
{
    /**
     * @api
     * @internal
     */
    public const BOTH = 1;

    /**
     * @api
     */
    public const API = 2;

    /**
     * @api
     * @internal
     */
    public int $both = 0;

    public function __construct(
        /**
         * @api
         * @internal
         */
        public int $promoted,
        public int $unmarked,
    ) {}

    /**
     * @api
     * @internal
     */
    public function both(): void {}

    /**
     * @internal
     */
    public function internal(): object
    {
        return new class {};
    }

    public function unmarked(): void {}
}

final class Unmarked {}

/**
 * mentions {@internal an inline tag} and the word @apis
 */
final class Inline {}

/**
 * @api
 * @internal
 */
interface Both {}

/**
 * @api since 1.0
 * @api
 */
interface Twice {}

/**
 * @internal
 */
enum Closed
{
    /**
     * @api
     */
    case Open;

    /**
     * @internal
     */
    case Shut;

    /**
     * @api
     */
    public function open(): void {}

    public function unmarked(): void {}
}

