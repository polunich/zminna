<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain\RangeCoder;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeBounds;

final class RangeBoundsTest extends TestCase
{
    /**
     * the arithmetic of the coder doubles a range at most
     */
    #[Test]
    public function keepTwiceTheWidestRangeWithinAnIntegerOf32Bits(): void
    {
        $bounds = new RangeBounds(63);

        self::assertLessThan(2 ** 31, 2 * $bounds->initialWidth);
        self::assertGreaterThan(1_000_000, $bounds->leastWidth);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function wrongBases(): iterable
    {
        yield 'zero alone' => [
            1,
            'the base of the digits is 1; a base is 2 to 63.',
        ];
        yield 'range of more than 32 bits' => [
            64,
            'the base of the digits is 64; a base is 2 to 63.',
        ];
    }

    #[Test]
    #[DataProvider('wrongBases')]
    public function refuseABaseWithoutARange(int $base, string $message): void
    {
        $this->expectExceptionObject(new \DomainException($message));

        new RangeBounds($base);
    }
}
