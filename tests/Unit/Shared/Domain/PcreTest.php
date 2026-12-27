<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Domain\Pcre;
use Polunich\Zminna\Shared\Domain\PcreException;

final class PcreTest extends TestCase
{
    /**
     * a text with a byte that UTF-8 never holds:
     * the engine gives up a search of it in the mode of UTF-8
     */
    private const MALFORMED = "a\xFF";

    #[Test]
    public function givesTheFirstMatchFromTheOffsetOn(): void
    {
        self::assertSame(
            ['b2', '2'],
            Pcre::firstMatch('/b(\d)/', 'b1 b2', 1),
        );
    }

    #[Test]
    public function givesTheFirstMatchWithTheOffsetOfEachPart(): void
    {
        self::assertSame(
            [['b2', 3], ['2', 4]],
            Pcre::firstMatchWithOffsets('/b(\d)/', 'b1 b2', 1),
        );
    }

    #[Test]
    public function givesEveryMatchPartByPart(): void
    {
        self::assertSame(
            [['b1', 'b2'], ['1', '2']],
            Pcre::allMatches('/b(\d)/', 'b1 b2'),
        );
    }

    #[Test]
    public function givesNoMatchOfATextThatHoldsNone(): void
    {
        self::assertNull(Pcre::firstMatch('/b/', 'a'));
        self::assertNull(Pcre::firstMatchWithOffsets('/b/', 'a'));
        self::assertSame([[]], Pcre::allMatches('/b/', 'a'));
    }

    /**
     * @return iterable<string, array{\Closure(): mixed}>
     */
    public static function searchesThatTheEngineGivesUp(): iterable
    {
        yield 'for the first match' => [
            static fn(): mixed => Pcre::firstMatch('/a/u', self::MALFORMED),
        ];
        yield 'for the first match with offsets' => [
            static fn(): mixed
                => Pcre::firstMatchWithOffsets('/a/u', self::MALFORMED),
        ];
        yield 'for every match' => [
            static fn(): mixed => Pcre::allMatches('/a/u', self::MALFORMED),
        ];
    }

    /**
     * @param \Closure(): mixed $search
     */
    #[Test]
    #[DataProvider('searchesThatTheEngineGivesUp')]
    public function throwsWhereTheEngineGivesUpASearch(\Closure $search): void
    {
        $this->expectException(PcreException::class);
        $this->expectExceptionMessage('Malformed UTF-8 characters');

        $search();
    }
}
