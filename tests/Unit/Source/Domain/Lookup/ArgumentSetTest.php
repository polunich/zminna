<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Lookup;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

final class ArgumentSetTest extends TestCase
{
    #[Test]
    public function givesItsArgumentsSortedByName(): void
    {
        $argumentSet = new ArgumentSet([
            'meta' => '_ship_date',
            'id' => '616',
            'field_2' => 'a.b',
        ]);

        self::assertSame(
            ['field_2' => 'a.b', 'id' => '616', 'meta' => '_ship_date'],
            $argumentSet->toArray(),
        );
    }

    #[Test]
    public function givesTheValueOfAnArgumentByItsName(): void
    {
        $argumentSet = new ArgumentSet(['id' => '616', 'meta' => 'quantity']);

        self::assertSame('616', $argumentSet->get('id'));
        self::assertSame('quantity', $argumentSet->get('meta'));
    }

    #[Test]
    public function givesNullForAnArgumentThatTheTagDoesNotGive(): void
    {
        self::assertNull((new ArgumentSet(['id' => '616']))->get('meta'));
    }

    #[Test]
    public function holdsNoArgumentsWhenGivenNone(): void
    {
        self::assertSame([], (new ArgumentSet([]))->toArray());
    }

    /**
     * @return iterable<string, array{array<mixed>, string}>
     */
    public static function wrongArguments(): iterable
    {
        yield 'source' => [
            ['source' => 'a'],
            'a source gets no argument of the name "source".',
        ];
        yield 'format' => [
            ['format' => 'number'],
            'a source gets no argument of the name "format".',
        ];
        yield 'argument of a formatter' => [
            ['format_decimals' => '2'],
            'a source gets no argument of the name "format_decimals".',
        ];
        yield 'capital in a name' => [
            ['Id' => '1'],
            '"Id" cannot name an argument of a source or of a formatter',
        ];
        yield 'leading digit in a name' => [
            ['2a' => '1'],
            '"2a" cannot name an argument of a source or of a formatter',
        ];
        yield 'empty name' => [
            ['' => '1'],
            '"" cannot name an argument of a source or of a formatter',
        ];
        yield 'integer name' => [
            [5 => '1'],
            '5 cannot name an argument of a source or of a formatter',
        ];
        yield 'integer value' => [
            ['id' => 616],
            'the argument "id" has a value of type "int", not a string.',
        ];
        yield 'null value' => [
            ['id' => null],
            'the argument "id" has a value of type "null", not a string.',
        ];
        yield 'empty value' => [
            ['id' => ''],
            '"" cannot be the value of an argument of a tag',
        ];
        yield 'space at an end' => [
            ['id' => 'a '],
            '"a " cannot be the value of an argument of a tag',
        ];
        yield 'two spaces in a row' => [
            ['id' => 'a  b'],
            '"a  b" cannot be the value of an argument of a tag',
        ];
        yield 'two lines' => [
            ['id' => "a\nb"],
            '"a\nb" cannot be the value of an argument of a tag',
        ];
        yield 'character reference' => [
            ['id' => 'a&#8211;b'],
            '"a\u0026#8211;b" cannot be the value of an argument of a tag',
        ];
    }

    /**
     * @param array<mixed> $values
     */
    #[Test]
    #[DataProvider('wrongArguments')]
    public function refusesAnArgumentOutsideTheGrammarOfATag(
        array $values,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        // @phpstan-ignore argument.type (values of the wrong type)
        new ArgumentSet($values);
    }

    #[Test]
    public function quotesARefusedValueAsJsonWithoutMarkup(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            '"\u003Cb \u0026  \u0027\u0022\u003E" cannot be the value of'
            . ' an argument of a tag',
        );

        new ArgumentSet(['id' => '<b &  \'">']);
    }

    #[Test]
    public function keepsUnicodeAndSubstitutesInvalidUtf8InARefusedValue(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "\"a\u{FFFD}b\u{e9}\" cannot be the value of an argument of a tag",
        );

        new ArgumentSet(['id' => "a\xffb\u{e9}"]);
    }
}
