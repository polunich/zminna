<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout;

use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;
use Polunich\Zminna\Tools\Layout\AreaCheck;
use Polunich\Zminna\Tools\Layout\Areas;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class AreaCheckTest extends RuleTestCase
{
    private const ROOT = 'Polunich\Zminna\Tests\Tools\Layout\Data';

    /**
     * by module of the fixtures, the other modules that its code may name
     *
     * @var array<string, list<string>>
     */
    private array $modules = ['Tag' => [], 'Source' => ['Tag']];

    /**
     * by layer of the fixtures, the other layers that its code may name
     *
     * @var array<string, list<string>>
     */
    private array $layers = [
        'Domain' => [],
        'Application' => ['Domain'],
        'Infrastructure' => ['Application', 'Domain'],
    ];

    /**
     * the fixture, in `Source\Domain`, names `Source\Infrastructure`
     * by a `use` statement, in a docblock,
     * and by a function and a constant in the code,
     * then the root, a namespace in no area,
     * and `Tag\Domain` and an interface of PHP, which it may name
     */
    #[Test]
    public function refusesEachNameOfAnAreaThatItMayNotName(): void
    {
        $this->analyse([__DIR__ . '/data/source/Source/Domain/Source.php'], [
            self::infrastructureFromDomain('Platform', 7),
            self::infrastructureFromDomain('Platform', 14),
            self::crossing('Source\Domain', 'CompositionRoot', 'the root', 17),
            self::nameInNoArea('Source\Domain', 'Elsewhere\Thing', 18),
            self::infrastructureFromDomain('helper', 19),
            self::infrastructureFromDomain('LIMIT', 21),
        ]);
    }

    #[Test]
    public function allowsTheAreasThatAnAreaMayName(): void
    {
        $this->analyse([
            __DIR__ . '/data/source/Source/Infrastructure/Platform.php',
            __DIR__ . '/data/source/Source/Infrastructure/Hooks.php',
            __DIR__ . '/data/source/Tag/Domain/Grammar.php',
        ], []);
    }

    #[Test]
    public function letsTheRootNameEveryArea(): void
    {
        $this->analyse([__DIR__ . '/data/source/CompositionRoot.php'], []);
    }

    /**
     * the fixture, at the root, names a namespace in no area
     */
    #[Test]
    public function refusesANameInNoAreaAtTheRoot(): void
    {
        $this->analyse([__DIR__ . '/data/source/Loader.php'], [
            self::nameInNoArea('the root', 'Elsewhere\Thing', 13),
        ]);
    }

    /**
     * the fixture names one class twice on a line
     */
    #[Test]
    public function refusesANameOnceOnALine(): void
    {
        $this->analyse([__DIR__ . '/data/source/Source/Domain/Repeated.php'], [
            self::infrastructureFromDomain('Platform', 13),
        ]);
    }

    #[Test]
    public function judgesEachNameByTheAreaOfTheNamespaceThatNamesIt(): void
    {
        $this->analyse([__DIR__ . '/data/source/Namespaces.php'], [
            self::crossing(
                'Tag\Domain',
                'Source\Domain\Source',
                'Source\Domain',
                8,
            ),
        ]);
    }

    #[Test]
    public function leavesTheFilesOutsideTheSourceAlone(): void
    {
        $this->analyse([__DIR__ . '/data/outside.php'], []);
    }

    #[Test]
    public function listsEveryCrossingWithoutDependencies(): void
    {
        $this->modules = ['Tag' => [], 'Source' => []];
        $this->layers = [
            'Domain' => [],
            'Application' => [],
            'Infrastructure' => [],
        ];
        $file = __DIR__ . '/data/source/Source/Infrastructure/Platform.php';

        $this->analyse([$file], [
            self::crossingWithoutDependencies('Source\Domain', 'Source', 7),
            self::crossingWithoutDependencies('Tag\Domain', 'Grammar', 8),
            self::crossingWithoutDependencies('Source\Domain', 'Source', 14),
            self::crossingWithoutDependencies('Tag\Domain', 'Grammar', 16),
            self::crossingWithoutDependencies('Tag\Domain', 'Grammar', 18),
        ]);
    }

    protected function getRule(): Rule
    {
        return CheckRules::running(self::getContainer(), [
            new AreaCheck(
                new SourceDirectory(__DIR__ . '/data/source'),
                new Areas(
                    self::ROOT,
                    $this->modules,
                    $this->layers,
                    ['Domain', 'Application'],
                    [],
                ),
            ),
        ]);
    }

    /**
     * the error for a name that lies in the other area,
     * which the area may not name
     *
     * @return array{string, int}
     */
    private static function crossing(
        string $area,
        string $name,
        string $other,
        int $line,
        string $allowed = '',
    ): array {
        $allowedByArea = [
            'Source\Domain' => 'Tag\Domain',
            'Source\Infrastructure' => 'Source\Application, Source\Domain,'
                . ' Tag\Application, Tag\Domain',
            'Tag\Domain' => 'no other area',
        ];

        return [
            sprintf(
                '%s names %s\%s, which lies %s; %s may name %s.',
                $area,
                self::ROOT,
                $name,
                $other === 'the root' ? 'at the root' : 'in ' . $other,
                $area,
                $allowed === '' ? $allowedByArea[$area] : $allowed,
            ),
            $line,
        ];
    }

    /**
     * the error for a name of `Source\Infrastructure`
     * that `Source\Domain` names
     *
     * @return array{string, int}
     */
    private static function infrastructureFromDomain(
        string $name,
        int $line,
    ): array {
        return self::crossing(
            'Source\Domain',
            'Source\Infrastructure\\' . $name,
            'Source\Infrastructure',
            $line,
        );
    }

    /**
     * the error for a name of another area
     * that `Source\Infrastructure` names, when no area may name another one
     *
     * @return array{string, int}
     */
    private static function crossingWithoutDependencies(
        string $other,
        string $name,
        int $line,
    ): array {
        return self::crossing(
            'Source\Infrastructure',
            $other . '\\' . $name,
            $other,
            $line,
            'no other area',
        );
    }

    /**
     * the error for a name of the package that lies in no area
     *
     * @return array{string, int}
     */
    private static function nameInNoArea(
        string $area,
        string $name,
        int $line,
    ): array {
        return [
            sprintf(
                '%s names %s\%s, which lies in no area: neither at the root nor in a layer of a module that phpstan.dist.neon lists.',
                $area,
                self::ROOT,
                $name,
            ),
            $line,
        ];
    }
}
