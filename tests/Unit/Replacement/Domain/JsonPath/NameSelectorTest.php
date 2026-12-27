<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\NameSelector;

final class NameSelectorTest extends TestCase
{
    #[Test]
    public function selectsTheMemberOfTheName(): void
    {
        self::assertSame(
            ['b'],
            (new NameSelector('b'))->keys(['a' => 1, 'b' => 2], false),
        );
    }

    /**
     * PHP holds the name of a member that is a decimal integer
     * as an integer key
     */
    #[Test]
    public function selectsAMemberWhoseNameIsAnInteger(): void
    {
        self::assertSame(
            ['1'],
            (new NameSelector('1'))->keys([1 => 'a', 'b' => 'c'], false),
        );
    }

    #[Test]
    public function selectsNothingWithoutTheName(): void
    {
        self::assertSame([], (new NameSelector('c'))->keys(['a' => 1], false));
    }

    #[Test]
    public function selectsNothingFromAnArray(): void
    {
        self::assertSame([], (new NameSelector('0'))->keys(['a'], true));
    }
}
