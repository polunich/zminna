<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath\QueryArgument;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\Location;

final class LocationTest extends TestCase
{
    /**
     * each location by its keys, with its normalized path
     *
     * @return iterable<string, array{list<int|string>, string}>
     */
    public static function locations(): iterable
    {
        yield 'root' => [[], '$'];
        yield 'member and element' => [['a', 0, 'b'], "\$['a'][0]['b']"];
        yield 'member whose name is a decimal integer' => [['1'], "\$['1']"];
        yield 'apostrophe and backslash' => [["it's\\"], "\$['it\\'s\\\\']"];
        yield 'quote and slash' => [['"/'], "\$['\"/']"];
        yield 'control characters with a letter' => [
            ["\x08\x09\x0A\x0C\x0D"],
            "\$['\\b\\t\\n\\f\\r']",
        ];
        yield 'other control characters' => [
            ["\x00\x0B\x1F"],
            "\$['\\u0000\\u000b\\u001f']",
        ];
        yield 'characters beyond ASCII' => [["\u{E9}"], "\$['\u{E9}']"];
    }

    /**
     * @param list<int|string> $keys
     */
    #[Test]
    #[DataProvider('locations')]
    public function writesItsNormalizedPath(array $keys, string $path): void
    {
        self::assertSame($path, (new Location($keys))->normalizedPath());
    }

    #[Test]
    public function writesTheNormalizedPathsOfTheNodesThatLeadToIt(): void
    {
        self::assertSame(
            ['$', "\$['a']", "\$['a'][0]"],
            (new Location(['a', 0]))->normalizedPathsFromRoot(),
        );
    }

    #[Test]
    public function leadsToAnElementOfAnArrayAndToAMemberOfAnObject(): void
    {
        self::assertSame(
            "\$['a'][0]['1']",
            (new Location())->member('a')
                ->element(0)
                ->member('1')
                ->normalizedPath(),
        );
    }
}
