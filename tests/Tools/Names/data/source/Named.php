<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Data\Named;

const LIMIT = 1;

function helper(): void {}

/**
 * @phpstan-type Pair array{Platform, Platform}
 */
class Platform
{
    public const DEFAULT = 1;
    public const KIND_A = 'a';
}

/**
 * @template T
 */
class Box {}

interface Port {}

/**
 * @template T
 */
trait Helping {}

final class Failure extends \RuntimeException {}
