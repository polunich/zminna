<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Description;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Description\Search;

final class SearchTest extends TestCase
{
    #[Test]
    public function holdsTheParameterTheTextAndTheCount(): void
    {
        $search = new Search('id', 'Dubai Opera', 100);

        self::assertSame('id', $search->parameter());
        self::assertSame('Dubai Opera', $search->text());
        self::assertSame(100, $search->count());
    }

    #[Test]
    public function asksForTenValuesByDefault(): void
    {
        self::assertSame(10, (new Search('id', ''))->count());
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function wrongSearches(): iterable
    {
        yield 'parameter outside the grammar' => [
            'Id',
            10,
            '"Id" cannot name an argument of a source or of a formatter',
        ];
        yield 'parameter that no source gets' => [
            'format_decimals',
            10,
            'a source gets no argument of the name "format_decimals".',
        ];
        yield 'no value' => [
            'id',
            0,
            'a search asks for 1 to 100 values, not 0.',
        ];
        yield 'more values than a page' => [
            'id',
            101,
            'a search asks for 1 to 100 values, not 101.',
        ];
    }

    #[Test]
    #[DataProvider('wrongSearches')]
    public function refusesAWrongSearch(
        string $parameter,
        int $count,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new Search($parameter, 'opera', $count);
    }
}
