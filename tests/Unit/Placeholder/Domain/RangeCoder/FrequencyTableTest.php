<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain\RangeCoder;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\FrequencyTable;
use Polunich\Zminna\Placeholder\Domain\RangeCoder\RangeBounds;

final class FrequencyTableTest extends TestCase
{
    #[Test]
    public function givesEachSymbolAsManyPlacesAsItsFrequency(): void
    {
        $table = new FrequencyTable(
            ['a' => 2, 'b' => 1, 'c' => 3],
            new RangeBounds(60),
        );

        self::assertSame(['a', 'a', 'b', 'c', 'c', 'c'], $table->places);
        self::assertSame(
            ['a' => [0, 2], 'b' => [2, 1], 'c' => [3, 3]],
            $table->slices,
        );
    }

    /**
     * a symbol without a place would leave the encoder a range of no width
     */
    #[Test]
    public function refusesAFrequencyBelowOne(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'the symbol "b" has the frequency 0; a frequency is 1 or more.',
        );

        new FrequencyTable(['a' => 2, 'b' => 0], new RangeBounds(60));
    }

    /**
     * the narrowest range of a coder of the base 3 has the width 81,
     * so that with one place more no symbol would get a part of it
     */
    #[Test]
    public function refusesFrequenciesThatTheNarrowestRangeCannotHold(): void
    {
        $bounds = new RangeBounds(3);
        $table = new FrequencyTable(['a' => 80, 'b' => 1], $bounds);
        self::assertCount(81, $table->places);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage(
            'the frequencies of a table add up to 82;'
                . ' the sum is at most 81 for digits of the base 3.',
        );

        new FrequencyTable(['a' => 81, 'b' => 1], $bounds);
    }

    /**
     * PHP turns a key such as `7` into an integer
     */
    #[Test]
    public function keepsADigitAsASymbolOfText(): void
    {
        self::assertSame(
            ['7', '7'],
            (new FrequencyTable(['7' => 2], new RangeBounds(60)))->places,
        );
    }
}
