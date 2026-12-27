<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;
use Polunich\Zminna\Tools\Layout\Areas;
use Polunich\Zminna\Tools\Layout\WordPressCheck;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * @extends RuleTestCase<CompositeRule>
 */
final class WordPressCheckTest extends RuleTestCase
{
    private const ROOT = 'Polunich\Zminna\Tests\Tools\Layout\Data';

    /**
     * the fixture names classes, functions and constants
     * of WordPress, which the analysis does not know,
     * of a plugin, all but one of which it knows from `plugin.php`,
     * of PHP and of the package.
     * it names them by `use` statements, in a docblock and in its code,
     * qualified and not
     */
    #[Test]
    public function refusesEveryNameThatPhpDoesNotDeclare(): void
    {
        $this->analyse([
            __DIR__ . '/data/source/Tag/Domain/Scanner.php',
            __DIR__ . '/data/plugin.php',
        ], [
            self::refused('class', 'WP_Post', 7),
            self::refused('function', 'add_filter', 9),
            self::refused('constant', 'ABSPATH', 11),
            self::refused('class', 'WP_Term', 15),
            self::refused('class', 'WP_Post', 18),
            self::refused('function', 'add_filter', 20),
            self::refused('function', 'apply_filters', 21),
            self::refused('function', 'acme_known', 22),
            self::refused('function', 'acme_unknown', 23),
            self::refused('constant', 'ABSPATH', 25),
            self::refused('constant', 'ACME_KNOWN', 25),
            self::refused('constant', 'WP_CONTENT_DIR', 25),
            self::refused('class', 'Acme_Known', 27),
        ]);
    }

    /**
     * the layer is given a function, a class and a namespace.
     * a name that only starts as one of them is not given:
     * `Acme\LibraryOfOthers\Request` and `WP_Post_Type`
     */
    #[Test]
    public function letsALayerNameWhatItIsGivenAlone(): void
    {
        $given = 'add_filter, WP_Post, Acme\Library\\';

        $this->analyse(
            [__DIR__ . '/data/source/Source/Presentation/Handler.php'],
            [
                self::refused(
                    'class',
                    'Acme\LibraryOfOthers\Request',
                    8,
                    'Source\Presentation',
                    'only ' . $given,
                ),
                self::refused(
                    'class',
                    'Acme\LibraryOfOthers\Request',
                    12,
                    'Source\Presentation',
                    'only ' . $given,
                ),
                self::refused(
                    'function',
                    'get_post',
                    16,
                    'Source\Presentation',
                    'only ' . $given,
                ),
                self::refused(
                    'class',
                    'WP_Post_Type',
                    21,
                    'Source\Presentation',
                    'only ' . $given,
                ),
            ],
        );
    }

    /**
     * the fixture names one function twice on a line
     */
    #[Test]
    public function refusesANameOnceOnALine(): void
    {
        $this->analyse(
            [__DIR__ . '/data/source/Source/Domain/Repeated.php'],
            [self::refused('function', 'add_filter', 11, 'Source\Domain')],
        );
    }

    #[Test]
    public function letsALayerThatRunsWithWordPressNameIt(): void
    {
        $this->analyse(
            [__DIR__ . '/data/source/Source/Infrastructure/Hooks.php'],
            [],
        );
    }

    #[Test]
    public function leavesTheFilesOutsideTheSourceAlone(): void
    {
        $this->analyse([__DIR__ . '/data/outside.php'], []);
    }

    protected function getRule(): Rule
    {
        return CheckRules::running(self::getContainer(), [
            new WordPressCheck(
                new SourceDirectory(__DIR__ . '/data/source'),
                new Areas(
                    self::ROOT,
                    ['Tag' => [], 'Source' => ['Tag']],
                    [
                        'Domain' => [],
                        'Application' => ['Domain'],
                        'Presentation' => ['Application', 'Domain'],
                        'Infrastructure' => ['Application', 'Domain'],
                    ],
                    ['Domain', 'Application'],
                    [],
                ),
                new Declarations(
                    self::getContainer()->getByType(ReflectionProvider::class),
                ),
                [
                    'Domain' => [],
                    'Application' => [],
                    'Presentation' => ['add_filter', 'WP_Post', 'Acme\Library\\'],
                ],
            ),
        ]);
    }

    /**
     * @return array{string, int}
     */
    private static function refused(
        string $kind,
        string $name,
        int $line,
        string $area = 'Tag\Domain',
        string $allowed = 'none',
    ): array {
        return [
            sprintf(
                '%1$s names the %2$s %3$s, which PHP does not declare. of such names, the code of %1$s may hold %4$s.',
                $area,
                $kind,
                $name,
                $allowed,
            ),
            $line,
        ];
    }
}
