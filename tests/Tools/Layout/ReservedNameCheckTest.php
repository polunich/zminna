<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout;

use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;
use Polunich\Zminna\Tools\Layout\ReservedNameCheck;
use Polunich\Zminna\Tools\Requirements\PackageCode;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class ReservedNameCheckTest extends RuleTestCase
{
    /**
     * the fixture names the reserved function under an alias,
     * in another case and as a closure, two of them on one line,
     * and a function that no class reserves
     */
    #[Test]
    public function refusesAReservedNameOutsideItsClass(): void
    {
        $this->analyse(
            [__DIR__ . '/data/source/Source/Presentation/HookListener.php'],
            [
                self::refused('add_filter', 7),
                self::refused('add_filter', 14),
                self::refused('Add_Filter', 15),
                self::refused('add_filter', 15),
            ],
        );
    }

    #[Test]
    public function leavesTheNameToItsClass(): void
    {
        $this->analyse(
            [__DIR__ . '/data/source/Source/Presentation/HookAdder.php'],
            [],
        );
    }

    #[Test]
    public function checksTheFilesOfThePackageOutsideTheSource(): void
    {
        $this->analyse(
            [__DIR__ . '/data/package.php'],
            [self::refused('add_filter', 5)],
        );
    }

    #[Test]
    public function leavesTheFilesOutsideThePackageAlone(): void
    {
        $this->analyse([__DIR__ . '/data/outside.php'], []);
    }

    protected function getRule(): Rule
    {
        return CheckRules::running(self::getContainer(), [
            new ReservedNameCheck(
                new PackageCode(
                    [__DIR__ . '/data/source'],
                    [__DIR__ . '/data/package.php'],
                ),
                [
                    __DIR__ . '/data/source/Source/Presentation/HookAdder.php'
                        => ['add_filter'],
                ],
            ),
        ]);
    }

    /**
     * @return array{string, int}
     */
    private static function refused(string $name, int $line): array
    {
        return [
            sprintf(
                'the code names the function %s, which HookAdder alone may name.',
                $name,
            ),
            $line,
        ];
    }
}
