<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\PublicApi;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\PublicApi\ClosedSurfaceRule;
use Polunich\Zminna\Tools\PublicApi\MarkerReader;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * @extends RuleTestCase<ClosedSurfaceRule>
 */
final class ClosedSurfaceRuleTest extends RuleTestCase
{
    private const FIXTURES = __NAMESPACE__ . '\Data\Surface';

    #[Test]
    public function refusesEachClassWithoutApiThatThePublicApiNames(): void
    {
        $this->analyse([__DIR__ . '/data/source/surface.php'], [
            [self::declaration('Hidden'), 54],
            [self::declaration('HiddenBase'), 54],
            [self::declaration('HiddenInterface'), 54],
            [self::member('HIDDEN', 'Hidden'), 61],
            [self::member('KIND', 'HiddenKind'), 65],
            [self::member('$property', 'Hidden'), 67],
            [self::member('__construct()', 'Hidden'), 72],
            [self::member('returns()', 'Hidden'), 82],
            [self::member('returnsInDocblock()', 'Hidden'), 90],
            [self::member('throws()', 'HiddenException'), 98],
            [self::member('bound()', 'Hidden'), 105],
            [self::member('writes()', 'Hidden'), 115],
            [self::declaration('Hidden', 'Extending'), 182],
            [self::declaration('Hidden', 'Using'), 199],
            [self::declaration('HiddenTrait', 'UsingHidden'), 210],
        ]);
    }

    #[Test]
    public function leavesTheFilesOutsideTheSourceAlone(): void
    {
        $this->analyse([__DIR__ . '/data/outside.php'], []);
    }

    private static function declaration(
        string $closedName,
        string $class = 'Api',
    ): string {
        return sprintf(
            'class %s\\%s carries @api and names %s\\%s in its declaration; each'
            . ' class of source/ that it names must carry @api.',
            self::FIXTURES,
            $class,
            self::FIXTURES,
            $closedName,
        );
    }

    private static function member(string $member, string $closedName): string
    {
        return sprintf(
            '%s\\Api::%s is public API and names %s\\%s; each class of source/ that it names must carry @api.',
            self::FIXTURES,
            $member,
            self::FIXTURES,
            $closedName,
        );
    }

    protected function getRule(): Rule
    {
        $container = self::getContainer();

        return new ClosedSurfaceRule(
            new SourceDirectory(__DIR__ . '/data/source'),
            new MarkerReader($container->getByType(FileTypeMapper::class)),
            $container->getByType(ReflectionProvider::class),
            $container->getByType(FileTypeMapper::class),
        );
    }
}
