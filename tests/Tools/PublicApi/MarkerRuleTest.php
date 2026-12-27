<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\PublicApi;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPStan\Type\FileTypeMapper;
use PHPUnit\Framework\Attributes\Test;
use Polunich\Zminna\Tools\PublicApi\MarkerReader;
use Polunich\Zminna\Tools\PublicApi\MarkerRule;
use Polunich\Zminna\Tools\SourceDirectory;

/**
 * @extends RuleTestCase<MarkerRule>
 */
final class MarkerRuleTest extends RuleTestCase
{
    private const FIXTURES = __NAMESPACE__ . '\Data\Markers';

    #[Test]
    public function refusesEachElementThatBreaksTheMarkersOfThePublicApi(): void
    {
        $this->analyse([__DIR__ . '/data/source/markers.php'], [
            [
                self::FIXTURES . '\Marked::BOTH carries both @api and'
                . ' @internal; it may carry only one of them.',
                16,
            ],
            [
                self::FIXTURES . '\Marked::$both carries both @api and'
                . ' @internal; it may carry only one of them.',
                27,
            ],
            [
                self::FIXTURES . '\Marked::$promoted carries both @api and'
                . ' @internal; it may carry only one of them.',
                34,
            ],
            [
                self::FIXTURES . '\Marked::both() carries both @api and'
                . ' @internal; it may carry only one of them.',
                42,
            ],
            [
                'class ' . self::FIXTURES . '\Unmarked carries no marker; it'
                . ' must carry exactly one of @api and @internal.',
                55,
            ],
            [
                'class ' . self::FIXTURES . '\Inline carries no marker; it'
                . ' must carry exactly one of @api and @internal.',
                60,
            ],
            [
                'interface ' . self::FIXTURES . '\Both carries @api and'
                . ' @internal; it must carry exactly one of @api and'
                . ' @internal.',
                66,
            ],
            [
                'interface ' . self::FIXTURES . '\Twice carries @api and @api;'
                . ' it must carry exactly one of @api and @internal.',
                72,
            ],
            [
                self::FIXTURES . '\Closed::Open carries @api, and its enum'
                . ' carries @internal; no member of a class with @internal may carry @api.',
                82,
            ],
            [
                self::FIXTURES . '\Closed::open() carries @api, and its enum'
                . ' carries @internal; no member of a class with @internal may carry @api.',
                92,
            ],
        ]);
    }

    #[Test]
    public function leavesTheFilesOutsideTheSourceAlone(): void
    {
        $this->analyse([__DIR__ . '/data/outside.php'], []);
    }

    protected function getRule(): Rule
    {
        return new MarkerRule(
            new SourceDirectory(__DIR__ . '/data/source'),
            new MarkerReader(
                self::getContainer()->getByType(FileTypeMapper::class),
            ),
        );
    }
}
