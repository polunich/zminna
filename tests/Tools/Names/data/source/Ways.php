<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Data;

use Polunich\Zminna\Tests\Tools\Names\Data\Named\Platform;
use function Polunich\Zminna\Tests\Tools\Names\Data\Named\helper;
use const Polunich\Zminna\Tests\Tools\Names\Data\Named\LIMIT;
use Polunich\Zminna\Tests\Tools\Names\Data\Named\{Box, Failure};
use Polunich\Zminna\Tests\Tools\Names\Data\Named\Port;
use Polunich\Zminna\Tests\Tools\Names\Data\Named;

/** @property Platform $property */
final class WithProperty {}

/** @method void method(Platform $parameter) */
final class WithMethodParameter {}

/** @method Platform method() */
final class WithMethodReturn {}

/** @method void method(int $parameter = Platform::DEFAULT) */
final class WithMethodDefault {}

/** @method void method<T of Platform>(T $parameter) */
final class WithMethodTemplate {}

/** @param Platform::KIND_* $kind */
function kind(string $kind): void {}

/** @mixin Platform */
final class WithMixin {}

/** @phpstan-import-type Pair from Platform */
final class WithImportedType {}

/** @phpstan-type Local Platform */
final class WithTypeAlias {}

/** @template T of Platform */
final class WithTemplateBound {}

/** @template T of object = Platform */
final class WithTemplateDefault {}

/** @extends Box<Platform> */
final class WithExtends extends Box {}

/** @implements \IteratorAggregate<int, Platform> */
final class WithImplements {}

/** @phpstan-require-extends Platform */
interface WithRequireExtends {}

/** @phpstan-sealed Platform */
interface WithSealed {}

final class WithUse
{
    /** @use Named\Helping<Platform> */
    use Named\Helping;
}

final class Calls
{
    /** @var Platform|null */
    private ?object $platform = null;

    public function call(Port $port): int
    {
        new \Polunich\Zminna\Tests\Tools\Names\Data\Named\Platform();
        \Polunich\Zminna\Tests\Tools\Names\Data\Named\Box::class;
        \Polunich\Zminna\Tests\Tools\Names\Data\Named\helper();
        helper();
        kind('a');
        strlen('a');

        return \Polunich\Zminna\Tests\Tools\Names\Data\Named\LIMIT
            + LIMIT
            + PHP_INT_SIZE;
    }

    /** @param Platform $value */
    public function parameter(object $value): void {}

    /** @param-out Platform $value */
    public function parameterOut(mixed &$value): void {}

    /** @param-closure-this Platform $callback */
    public function closureThis(\Closure $callback): void {}

    /** @return Platform */
    public function returned(): object
    {
        return new \stdClass();
    }

    /** @throws Failure */
    public function thrown(): void {}

    /** @phpstan-self-out Box<Platform> */
    public function selfOut(): void {}

    /** @phpstan-assert Platform $value */
    public function asserted(object $value): void {}

    public function nested(): object
    {
        $read = /** @param Platform $platform */ static fn(
            object $platform,
        ): object => $platform;

        return new class ($read) {
            /** @var Platform|null */
            public ?object $platform = null;

            public function __construct(public \Closure $read) {}

            /** @return Named\Port */
            public function port(): object
            {
                return ($this->read)(new \stdClass());
            }
        };
    }
}

/**
 * @phpstan-type Local int
 * @phpstan-import-type Pair from Port
 */
final class WithImportedTypeBesideTypeAlias {}

use Polunich\Zminna\Tests\Tools\Names\Data\Named\{function helper as help, const LIMIT as BOUND};

/** @phpstan-require-implements Port */
final class WithRequireImplements {}

/** @property-read Platform $read */
final class WithReadProperty {}

/** @property-write Platform $written */
final class WithWrittenProperty {}

/** @method void method<T of Platform>() */
final class WithMethodTemplateAlone {}
