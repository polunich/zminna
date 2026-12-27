<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Description;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Description\Choice;
use Polunich\Zminna\Source\Domain\Description\Parameter;

final class ParameterTest extends TestCase
{
    #[Test]
    public function takesAnyValueWithoutChoices(): void
    {
        $parameter = new Parameter('decimals', 'digits');

        self::assertSame('decimals', $parameter->name());
        self::assertSame('digits', $parameter->label());
        self::assertNull($parameter->choices());
        self::assertTrue($parameter->accepts('2'));
    }

    #[Test]
    public function takesOnlyTheValuesOfItsChoicesInTheirOrder(): void
    {
        $up = new Choice('half_away_from_zero', 'away from zero');
        $even = new Choice('half_even', 'to an even digit');
        $parameter = new Parameter(
            'rounding_mode',
            'rounding',
            // @phpstan-ignore argument.type (a caller may pass keys)
            ['b' => $up, 'a' => $even],
        );

        self::assertSame([$up, $even], $parameter->choices());
        self::assertTrue($parameter->accepts('half_even'));
        self::assertFalse($parameter->accepts('half_towards_zero'));
    }

    /**
     * PHP takes two numeric strings of one number as equal
     */
    #[Test]
    public function takesAValueOfAChoiceAsText(): void
    {
        $parameter = new Parameter('page', 'page', [new Choice('1', 'first')]);

        self::assertTrue($parameter->accepts('1'));
        self::assertFalse($parameter->accepts('01'));
    }

    /**
     * @return iterable<string, array{string, array<mixed>|null, string}>
     */
    public static function wrongParameters(): iterable
    {
        yield 'capital in the name' => [
            'Decimals',
            null,
            '"Decimals" cannot name an argument of a source or of a formatter',
        ];
        yield 'choice of another type' => [
            'rounding_mode',
            ['half_away_from_zero'],
            'a choice of "rounding_mode" is of type "string", not Choice.',
        ];
        yield 'two choices of one value' => [
            'rounding_mode',
            [
                new Choice('half_away_from_zero', 'up'),
                new Choice('half_away_from_zero', 'away from zero'),
            ],
            'two choices of "rounding_mode" have the value "half_away_from_zero".',
        ];
    }

    /**
     * @param array<mixed>|null $choices
     */
    #[Test]
    #[DataProvider('wrongParameters')]
    public function refusesAWrongNameOrChoice(
        string $name,
        ?array $choices,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        // @phpstan-ignore argument.type (the test breaks the contract)
        new Parameter($name, 'label', $choices);
    }
}
