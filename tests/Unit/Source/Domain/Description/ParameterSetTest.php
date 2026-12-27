<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Description;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;

final class ParameterSetTest extends TestCase
{
    #[Test]
    public function holdsTheRequiredAndTheOptionalNamesAsLists(): void
    {
        // @phpstan-ignore argument.type (a caller may pass keys)
        $parameterSet = new ParameterSet(['b' => 'id', 'a' => 'field'], ['x']);

        self::assertSame(['id', 'field'], $parameterSet->required());
        self::assertSame(['x'], $parameterSet->optional());
    }

    #[Test]
    public function holdsNoOptionalNameByDefault(): void
    {
        self::assertSame([], (new ParameterSet(['id']))->optional());
    }

    /**
     * @return iterable<string, array{array<mixed>, array<mixed>, string}>
     */
    public static function wrongParameterSets(): iterable
    {
        yield 'name of another type' => [
            [1],
            [],
            'a name of a parameter set is of type "int", not a string.',
        ];
        yield 'name twice in the required ones' => [
            ['name', 'id', 'id'],
            [],
            'the name "id" stands twice in a parameter set.',
        ];
        yield 'name required and optional' => [
            ['id'],
            ['id'],
            'the name "id" stands twice in a parameter set.',
        ];
    }

    /**
     * @param array<mixed> $required
     * @param array<mixed> $optional
     */
    #[Test]
    #[DataProvider('wrongParameterSets')]
    public function refusesANameOfAnotherTypeOrTwice(
        array $required,
        array $optional,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new ParameterSet(
            // @phpstan-ignore argument.type (the test breaks the contract)
            $required,
            // @phpstan-ignore argument.type (the test breaks the contract)
            $optional,
        );
    }
}
