<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\PublicApi\Data\Surface;

use Polunich\Zminna\Tests\Tools\PublicApi\Data\Outside\Unmarked;

/**
 * @api
 */
final class Shown {}

/**
 * @internal
 */
final class Hidden {}

/**
 * @internal
 */
abstract class HiddenBase {}

/**
 * @internal
 */
interface HiddenInterface {}

/**
 * @internal
 */
final class HiddenException extends \RuntimeException {}

/**
 * @internal
 */
enum HiddenKind
{
    case First;
}

/**
 * @template T
 *
 * @api
 */
interface Box {}

/**
 * @implements Box<Hidden>
 *
 * @api
 */
final class Api extends HiddenBase implements HiddenInterface, Box
{
    private const CLOSED = Hidden::class;

    /**
     * @var class-string<Hidden>
     */
    public const HIDDEN = Hidden::class;

    public const NAME = 'name';

    public const HiddenKind KIND = HiddenKind::First;

    public Hidden $property;

    /**
     * @api
     */
    public function __construct(Hidden $hidden, public ?Shown $shown = null)
    {
        $this->property = $hidden;
    }

    public function shown(Shown $shown): Shown
    {
        return $shown;
    }

    public function returns(): Hidden
    {
        return $this->property;
    }

    /**
     * @return list<Hidden>
     */
    public function returnsInDocblock(): array
    {
        return [$this->property];
    }

    /**
     * @throws HiddenException
     */
    public function throws(): void {}

    /**
     * @template T of Hidden
     *
     * @param T $value
     */
    public function bound(object $value): void {}

    public function outside(\RuntimeException $error): \Throwable
    {
        return $error;
    }

    /**
     * @param-out Hidden $value
     */
    public function writes(mixed &$value): void
    {
        $value = new Hidden();
    }

    public function undeclared(Undeclared $undeclared): void {}

    public function anonymous(): object
    {
        return new /** @api */ class {
            public function returns(): Hidden
            {
                return new Hidden();
            }
        };
    }

    /**
     * @internal
     */
    public function internal(Hidden $hidden): void {}

    private function hidden(Hidden $hidden): void {}
}

/**
 * @api
 */
final class ConstructedByZminna
{
    public function __construct(Hidden $hidden) {}
}

/**
 * @internal
 */
final class Internal
{
    public function returns(): Hidden
    {
        return new Hidden();
    }
}

/**
 * @api
 */
final class Outside
{
    public function returns(): Unmarked
    {
        return new Unmarked();
    }
}

/**
 * @template T
 *
 * @api
 */
abstract class Holder {}

/**
 * @extends Holder<Hidden>
 *
 * @api
 */
final class Extending extends Holder {}

/**
 * @template T
 *
 * @api
 */
trait Carrier {}

/**
 * @internal
 */
trait HiddenTrait {}

/**
 * @api
 */
final class Using
{
    /**
     * @use Carrier<Hidden>
     */
    use Carrier;
}

/**
 * @api
 */
final class UsingHidden
{
    use HiddenTrait;
}
