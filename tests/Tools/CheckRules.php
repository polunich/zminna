<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools;

use PHPStan\DependencyInjection\Container;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Testing\CompositeRule;
use PHPStan\Type\FileTypeMapper;
use Polunich\Zminna\Tools\Names\Check\Check;
use Polunich\Zminna\Tools\Names\Check\Checks;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Names\Reader\Reader;
use Polunich\Zminna\Tools\Names\Rule\ClassDocblockRule;
use Polunich\Zminna\Tools\Names\Rule\CodeRule;
use Polunich\Zminna\Tools\Names\Rule\DocblockRule;
use Polunich\Zminna\Tools\Names\Rule\FunctionDocblockRule;
use Polunich\Zminna\Tools\Names\Rule\MethodDocblockRule;

/**
 * the rules that run checks of names over the code of a file
 * and over each of its docblocks,
 * as `phpstan.dist.neon` registers them
 */
final class CheckRules
{
    /**
     * @param Container $container the container of the test, which holds
     *        its configuration
     * @param list<Check> $checks
     */
    public static function running(
        Container $container,
        array $checks,
    ): CompositeRule {
        $runner = new Checks(
            new Reader(
                $container->getByType(FileTypeMapper::class),
                new Declarations(
                    $container->getByType(ReflectionProvider::class),
                ),
            ),
            $checks,
        );

        // @phpstan-ignore argument.type (each rule takes its own type of node)
        return new CompositeRule([
            new CodeRule($runner),
            new DocblockRule($runner),
            new ClassDocblockRule($runner),
            new MethodDocblockRule($runner),
            new FunctionDocblockRule($runner),
        ]);
    }
}
