<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain\Description;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Description\Description;
use Polunich\Zminna\Source\Domain\Description\Parameter;
use Polunich\Zminna\Source\Domain\Description\ParameterSet;

final class DescriptionTest extends TestCase
{
    #[Test]
    public function holdsTheLabelTheParametersAndTheParameterSets(): void
    {
        $id = new Parameter('id', 'ID');
        $field = new Parameter('field', 'field');
        $parameterSet = new ParameterSet(['id', 'field']);
        $description = new Description(
            'post',
            // @phpstan-ignore argument.type (a caller may pass keys)
            ['b' => $id, 'a' => $field],
            // @phpstan-ignore argument.type (a caller may pass keys)
            ['c' => $parameterSet],
        );

        self::assertSame('post', $description->label());
        self::assertSame([$id, $field], $description->parameters());
        self::assertSame($field, $description->parameter('field'));
        self::assertNull($description->parameter('meta'));
        self::assertSame([$parameterSet], $description->parameterSets());
    }

    #[Test]
    public function holdsNoParameterAndNoParameterSetByDefault(): void
    {
        $description = new Description('number');

        self::assertSame([], $description->parameters());
        self::assertSame([], $description->parameterSets());
    }

    /**
     * @return iterable<string, array{array<mixed>, array<mixed>, string}>
     */
    public static function wrongDescriptions(): iterable
    {
        yield 'parameter of another type' => [
            ['id'],
            [],
            'a parameter is of type "string", not Parameter.',
        ];
        yield 'two parameters of one name' => [
            [new Parameter('id', 'ID'), new Parameter('id', 'post')],
            [],
            'two parameters have the name "id".',
        ];
        yield 'parameter set of another type' => [
            [new Parameter('id', 'ID')],
            [['id']],
            'a parameter set is of type "array", not ParameterSet.',
        ];
        yield 'parameter set with an unknown parameter' => [
            [new Parameter('id', 'ID')],
            [new ParameterSet(['id'], ['meta'])],
            'a parameter set names "meta", which no parameter has.',
        ];
    }

    /**
     * @param array<mixed> $parameters
     * @param array<mixed> $parameterSets
     */
    #[Test]
    #[DataProvider('wrongDescriptions')]
    public function refusesAWrongParameterOrParameterSet(
        array $parameters,
        array $parameterSets,
        string $message,
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new Description(
            'post',
            // @phpstan-ignore argument.type (the test breaks the contract)
            $parameters,
            // @phpstan-ignore argument.type (the test breaks the contract)
            $parameterSets,
        );
    }
}
