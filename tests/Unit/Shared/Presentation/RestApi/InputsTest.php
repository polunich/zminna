<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Shared\Presentation\RestApi;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Shared\Presentation\RestApi\Inputs;

final class InputsTest extends TestCase
{
    #[Test]
    public function givesTheValueOfTheTypeThatTheRouteReads(): void
    {
        $object = new \ArrayObject();

        self::assertSame('0', Inputs::string('0'));
        self::assertSame(0, Inputs::integer(0));
        self::assertFalse(Inputs::boolean(false));
        self::assertSame([], Inputs::array([]));
        self::assertSame(
            $object,
            Inputs::instance($object, \ArrayObject::class),
        );
    }

    /**
     * @return iterable<string, array{\Closure(): mixed, string}>
     */
    public static function valuesOfAnotherType(): iterable
    {
        yield 'no string' => [
            static fn(): string => Inputs::string(5),
            'the codec of the route must give a value of type "string", not'
                . ' "int".',
        ];
        yield 'no integer' => [
            static fn(): int => Inputs::integer('5'),
            'the codec of the route must give a value of type "int", not'
                . ' "string".',
        ];
        yield 'no boolean' => [
            static fn(): bool => Inputs::boolean('true'),
            'the codec of the route must give a value of type "bool", not'
                . ' "string".',
        ];
        yield 'no object of the class' => [
            static fn(): object => Inputs::instance(
                new \stdClass(),
                \ArrayObject::class,
            ),
            'the codec of the route must give a value of type "ArrayObject",'
                . ' not "stdClass".',
        ];
        yield 'no array' => [
            static fn(): array => Inputs::array(null),
            'the codec of the route must give a value of type "array", not'
                . ' "null".',
        ];
    }

    /**
     * @param \Closure(): mixed $read
     */
    #[Test]
    #[DataProvider('valuesOfAnotherType')]
    public function refusesAValueOfAnotherType(
        \Closure $read,
        string $message,
    ): void {
        $this->expectExceptionObject(new \LogicException($message));

        $read();
    }
}
