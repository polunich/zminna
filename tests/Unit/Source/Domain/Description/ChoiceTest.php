<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Description;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Description\Choice;

final class ChoiceTest extends TestCase
{
    #[Test]
    public function holdsAValueAndItsLabel(): void
    {
        $choice = new Choice('half_even', 'to an even digit');

        self::assertSame('half_even', $choice->value());
        self::assertSame('to an even digit', $choice->label());
    }

    #[Test]
    public function refusesAValueOutsideTheGrammarOfATag(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            '"half  even" cannot be the value of an argument of a tag',
        );

        new Choice('half  even', 'to an even digit');
    }
}
