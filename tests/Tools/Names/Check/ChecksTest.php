<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Check;

use PHPStan\Rules\Rule;
use PHPStan\Testing\CompositeRule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tests\Tools\CheckRules;

/**
 * two spy checks: `source` covers `data/source/`,
 * and `nested` covers `data/source/nested/` in it
 *
 * @extends RuleTestCase<CompositeRule>
 */
final class ChecksTest extends RuleTestCase
{
    private const NAMED_CLASS = 'Polunich\Zminna\Tests\Tools\Names\Data\Named\Port';

    #[Test]
    public function runsEachCheckThatCoversTheFile(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/source/nested/Nested.php'], [
            self::read('source', 'class', self::NAMED_CLASS, 7),
            self::read('nested', 'class', self::NAMED_CLASS, 7),
            self::read('source', 'class', 'stdClass', 10),
            self::read('nested', 'class', 'stdClass', 10),
        ]);
    }

    #[Test]
    public function leavesOutEachCheckThatDoesNotCoverTheFile(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/source/global.php'], [
            self::read('source', 'class', self::NAMED_CLASS, 5, ''),
            self::read('source', 'class', 'stdClass', 8, ''),
        ]);
    }

    #[Test]
    public function readsNoFileThatNoCheckCovers(): void
    {
        $this->analyse([dirname(__DIR__) . '/data/outside.php'], []);
    }

    protected function getRule(): Rule
    {
        return CheckRules::running(self::getContainer(), [
            new CheckSpy('source', dirname(__DIR__) . '/data/source'),
            new CheckSpy('nested', dirname(__DIR__) . '/data/source/nested'),
        ]);
    }

    /**
     * the error of a spy for a name, read in the namespace of `Nested.php`,
     * or in the global one for ''
     *
     * @return array{string, int}
     */
    private static function read(
        string $label,
        string $kind,
        string $name,
        int $line,
        string $namespace = 'Polunich\Zminna\Tests\Tools\Names\Data\Nested',
    ): array {
        return [
            sprintf(
                '%s: %s %s in %s',
                $label,
                $kind,
                $name,
                $namespace === '' ? 'the global namespace' : $namespace,
            ),
            $line,
        ];
    }
}
