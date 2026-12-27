<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Domain\JsonPath;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Replacement\Domain\JsonPath\WildcardSelector;

final class WildcardSelectorTest extends TestCase
{
    #[Test]
    public function selectsEveryElementOfAnArrayInOrder(): void
    {
        self::assertSame(
            [0, 1, 2],
            (new WildcardSelector())->keys(['a', 'b', 'c'], true),
        );
    }

    #[Test]
    public function selectsEveryMemberOfAnObjectInOrder(): void
    {
        self::assertSame(
            ['b', 1],
            (new WildcardSelector())->keys(['b' => 'x', 1 => 'y'], false),
        );
    }
}
