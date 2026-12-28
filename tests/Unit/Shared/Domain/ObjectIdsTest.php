<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Domain\ObjectIds;

final class ObjectIdsTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, int|null}>
     */
    public static function values(): iterable
    {
        yield 'integer' => [7, 7];
        yield 'string of an integer' => ['7', 7];
        yield 'zero' => [0, null];
        yield 'string of zero' => ['0', null];
        yield 'negative' => [-7, null];
        yield 'leading zero' => ['07', null];
        yield 'space' => [' 7', null];
        yield 'fraction' => ['7.0', null];
        yield 'float' => [7.0, null];
        yield 'boolean' => [true, null];
        yield 'null' => [null, null];
        yield 'object' => [new \stdClass(), null];
    }

    #[Test]
    #[DataProvider('values')]
    public function givesTheIdOfAnObject(mixed $value, ?int $id): void
    {
        self::assertSame($id, ObjectIds::idFrom($value));
    }

    /**
     * @return iterable<string, array{mixed, list<int>}>
     */
    public static function valuesOfSeveral(): iterable
    {
        yield 'an ID alone' => ['7', [7]];
        yield 'an array' => [['a' => 7, 'b' => '8'], [7, 8]];
        yield 'an array with no ID in it' => [[7, 'x', null, 8], [7, 8]];
        yield 'no ID' => [null, []];
    }

    /**
     * @param list<int> $ids
     */
    #[Test]
    #[DataProvider('valuesOfSeveral')]
    public function givesTheIdsOfObjects(mixed $value, array $ids): void
    {
        self::assertSame($ids, ObjectIds::idsFrom($value));
    }
}
