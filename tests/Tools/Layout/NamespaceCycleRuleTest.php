<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout;

use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\Layout\Areas;
use Polunich\Zminna\Tools\Layout\NamespaceCycleRule;
use Polunich\Zminna\Tools\Layout\NamespaceDependencyCollector;
use Polunich\Zminna\Tools\Names\Declarations;
use Polunich\Zminna\Tools\Names\Reader\Reader;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * the rule over the namespaces of `Source\Application` of the fixtures:
 * `Registry` and `Report` name each other,
 * `Reading`, `Search` and `Suggestion` name one another in a circle,
 * and `Reading` names `Registry` as well
 *
 * @extends RuleTestCase<NamespaceCycleRule>
 */
final class NamespaceCycleRuleTest extends RuleTestCase
{
    private const ROOT = 'Polunich\Zminna\Tests\Tools\Layout\Data';

    private const APPLICATION = self::ROOT . '\Source\Application';

    private const DIRECTORY = __DIR__ . '/data/source/Source/Application';

    private string $sourceDirectory = __DIR__ . '/data/source';

    #[Test]
    public function letsNamespacesThatDependOneWayStand(): void
    {
        $this->analyse([
            self::DIRECTORY . '/Reading/Reader.php',
            self::DIRECTORY . '/Registry/Registry.php',
            self::DIRECTORY . '/Search/Search.php',
        ], []);
    }

    /**
     * each file gets one error for each namespace,
     * at the first name of it, however many it names
     */
    #[Test]
    public function refusesTwoNamespacesThatNameEachOther(): void
    {
        $this->analyse([
            self::DIRECTORY . '/Registry/Registry.php',
            self::DIRECTORY . '/Report/Report.php',
        ], [
            self::cycle('Registry', 'Report', 7),
            self::cycle('Report', 'Registry', 7),
        ]);
    }

    /**
     * `Registry`, which one of them names, is no part of the circle
     */
    #[Test]
    public function refusesACircleOfSeveralNamespaces(): void
    {
        $this->analyse([
            self::DIRECTORY . '/Reading/Reader.php',
            self::DIRECTORY . '/Registry/Registry.php',
            self::DIRECTORY . '/Search/Search.php',
            self::DIRECTORY . '/Suggestion/Suggestion.php',
        ], [
            self::cycle('Search', 'Suggestion', 7),
            self::cycle('Suggestion', 'Reading', 7),
            self::cycle('Reading', 'Search', 8),
        ]);
    }

    #[Test]
    public function leavesTheFilesOutsideTheSourceAlone(): void
    {
        $this->sourceDirectory = __DIR__ . '/data/source/Tag';

        $this->analyse([
            self::DIRECTORY . '/Registry/Registry.php',
            self::DIRECTORY . '/Report/Report.php',
        ], []);
    }

    protected function getRule(): Rule
    {
        return new NamespaceCycleRule();
    }

    /**
     * @return list<Collector<FileNode, mixed>>
     */
    protected function getCollectors(): array
    {
        return [
            new NamespaceDependencyCollector(
                new SourceDirectory($this->sourceDirectory),
                new Reader(
                    self::getContainer()->getByType(FileTypeMapper::class),
                    new Declarations(self::createReflectionProvider()),
                ),
                new Areas(self::ROOT, [], [], [], []),
            ),
        ];
    }

    /**
     * the error for a namespace that names another one of its circle
     *
     * @return array{string, int}
     */
    private static function cycle(
        string $namespace,
        string $other,
        int $line,
    ): array {
        return [
            sprintf(
                '%1$s\%2$s names %1$s\%3$s, which depends on it as well. move what both need to a namespace that names neither.',
                self::APPLICATION,
                $namespace,
                $other,
            ),
            $line,
        ];
    }
}
