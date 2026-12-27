<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Layout\Areas;
use Polunich\Zminna\Tools\Layout\NamespaceRule;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * @extends RuleTestCase<NamespaceRule>
 */
final class NamespaceRuleTest extends RuleTestCase
{
    private const ROOT = 'Polunich\Zminna\Tests\Tools\Layout\Data';

    #[Test]
    public function letsANamespaceOfAnAreaStand(): void
    {
        $this->analyse([
            __DIR__ . '/data/source/CompositionRoot.php',
            __DIR__ . '/data/source/Namespaces.php',
            __DIR__ . '/data/source/Source/Infrastructure/Platform.php',
        ], []);
    }

    /**
     * the file declares a namespace of an area before it
     */
    #[Test]
    public function refusesANamespaceInNoArea(): void
    {
        $this->analyse([__DIR__ . '/data/source/Elsewhere/Thing.php'], [
            [
                'the namespace ' . self::ROOT . '\Elsewhere lies in no area'
                . ': neither at the root nor in a layer of a module that phpstan.dist.neon lists.',
                9,
            ],
        ]);
    }

    #[Test]
    public function refusesTheGlobalNamespace(): void
    {
        $this->analyse([__DIR__ . '/data/source/Global/GlobalCode.php'], [
            [
                'the global namespace lies in no area: neither at the root nor in a layer of a module that phpstan.dist.neon lists.',
                1,
            ],
        ]);
    }

    #[Test]
    public function leavesTheFilesOutsideTheSourceAlone(): void
    {
        $this->analyse([
            __DIR__ . '/data/outside.php',
            __DIR__ . '/data/outside-global.php',
        ], []);
    }

    protected function getRule(): Rule
    {
        return new NamespaceRule(
            new SourceDirectory(__DIR__ . '/data/source'),
            new Areas(
                self::ROOT,
                ['Tag' => [], 'Source' => ['Tag']],
                [
                    'Domain' => [],
                    'Application' => ['Domain'],
                    'Infrastructure' => ['Application', 'Domain'],
                ],
                ['Domain', 'Application'],
                [],
            ),
        );
    }
}
