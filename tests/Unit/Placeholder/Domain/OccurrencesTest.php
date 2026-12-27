<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Placeholder\Domain;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Placeholder\Domain\Meaning;
use Polunich\Zminna\Placeholder\Domain\Occurrences;
use Polunich\Zminna\Placeholder\Domain\Placeholder;

final class OccurrencesTest extends TestCase
{
    #[Test]
    public function keepsThePlacesOfThosePlaceholdersThatAreReadable(): void
    {
        $first = new Placeholder('b', Meaning::nothing());
        $last = new Placeholder('d', Meaning::fallbackEnd('((/zminna))'));

        self::assertEquals(
            new Occurrences([3, 9], [4, 10], [$first, $last]),
            (new Occurrences(
                [0, 3, 6, 9],
                [1, 4, 7, 10],
                [
                    Placeholder::unreadable(),
                    $first,
                    Placeholder::unreadable(),
                    $last,
                ],
            ))->readable(),
        );
    }

    #[Test]
    public function tellTheTagsWhereEachPlaceholderDoes(): void
    {
        $tellsTag = new Placeholder('a', Meaning::fallbackEnd('((/zminna))'));

        self::assertTrue(
            (new Occurrences([0, 1], [1, 2], [$tellsTag, $tellsTag]))
                ->tellTags(),
        );
    }

    #[Test]
    public function tellNoTagsWhereOnePlaceholderDoesNot(): void
    {
        $tellsTag = new Placeholder('a', Meaning::fallbackEnd('((/zminna))'));
        $nothing = new Placeholder('b', Meaning::nothing());

        self::assertFalse(
            (new Occurrences([0, 1], [1, 2], [$tellsTag, $nothing]))
                ->tellTags(),
        );
        self::assertFalse(
            (new Occurrences(
                [0, 1],
                [1, 2],
                [Placeholder::unreadable(), $tellsTag],
            ))->tellTags(),
        );
    }
}
