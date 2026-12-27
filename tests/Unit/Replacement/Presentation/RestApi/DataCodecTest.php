<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Presentation\RestApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\Pointer;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\Zminna\Replacement\Presentation\RestApi\DataCodec;

final class DataCodecTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valuesOfJson(): iterable
    {
        yield 'string' => ['a'];
        yield 'integer' => [5];
        yield 'float' => [1.5];
        yield 'true' => [true];
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'list' => [['a', 1]];
        yield 'array without items' => [[]];
        yield 'object' => [(object) ['a' => ['b', (object) ['c' => null]]]];
    }

    #[Test]
    #[DataProvider('valuesOfJson')]
    public function takesAnyValueOfJsonAsItIs(mixed $value): void
    {
        $codec = new DataCodec();

        self::assertSame(
            [$value, $value],
            [
                $codec->decode(
                    $value,
                    Pointer::root(),
                    VisibilityFilter::anyOf(Lifecycle::Create),
                ),
                $codec->encode($value),
            ],
        );
    }

    #[Test]
    public function describesDataThatMayBeAnyValue(): void
    {
        self::assertEquals(
            new \stdClass(),
            (new DataCodec())
                ->schema(VisibilityFilter::anyOf(Lifecycle::Read))
                ->toObject(),
        );
    }

    /**
     * each with the message of its refusal,
     * which quotes a value as every message does (`MessageValue`):
     * as JSON, with an apostrophe as an escape
     *
     * @return iterable<string, array{mixed, string}>
     */
    public static function valuesThatJsonDoesNotHold(): iterable
    {
        $pet = new \stdClass();
        $pet->self = $pet;

        yield 'object of another class' => [
            new \ArrayObject(),
            'data must hold only values as JSON holds them, but holds a value of type "ArrayObject" at "$".',
        ];
        yield 'object of another class inside an array' => [
            ['items' => [new \ArrayObject()]],
            'data must hold only values as JSON holds them, but holds a value of type "ArrayObject" at "$[\u0027items\u0027][0]".',
        ];
        yield 'object inside itself' => [
            $pet,
            'data must hold only values as JSON holds them, but holds a value of type "stdClass" at "$[\u0027self\u0027]".',
        ];
    }

    #[Test]
    #[DataProvider('valuesThatJsonDoesNotHold')]
    public function refusesToEncodeAValueThatJsonDoesNotHold(
        mixed $value,
        string $message,
    ): void {
        $this->expectExceptionObject(new \InvalidArgumentException($message));

        (new DataCodec())->encode($value);
    }
}
