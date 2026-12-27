<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\IndexSelector;

final class IndexSelectorTest extends TestCase
{
    /**
     * each index with the key that it selects
     * in an array of three elements, or none
     *
     * @return iterable<string, array{int, list<int>}>
     */
    public static function indices(): iterable
    {
        yield 'first' => [0, [0]];
        yield 'last' => [2, [2]];
        yield 'past the end' => [3, []];
        yield 'last from the end' => [-1, [2]];
        yield 'first from the end' => [-3, [0]];
        yield 'before the start' => [-4, []];
    }

    /**
     * @param list<int> $keys
     */
    #[Test]
    #[DataProvider('indices')]
    public function selectsTheElementAtTheIndex(int $index, array $keys): void
    {
        self::assertSame(
            $keys,
            (new IndexSelector($index))->keys(['a', 'b', 'c'], true),
        );
    }

    #[Test]
    public function selectsNothingFromAnObject(): void
    {
        self::assertSame(
            [],
            (new IndexSelector(0))->keys([0 => 'a', 2 => 'b'], false),
        );
    }
}
