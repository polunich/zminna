<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Source\Domain;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Names;

final class NamesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function registeredNames(): iterable
    {
        yield 'letters' => ['petstore/pet'];
        yield 'hyphens' => ['my-plugin/pet-photo'];
        yield 'digits' => ['shop2/pet3'];
    }

    #[Test]
    #[DataProvider('registeredNames')]
    public function acceptsARegisteredName(string $name): void
    {
        self::assertTrue((new Names())->acceptsCustom($name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedCustomNames(): iterable
    {
        yield 'no namespace' => ['pet'];
        yield 'three parts' => ['petstore/pet/name'];
        yield 'empty namespace' => ['/pet'];
        yield 'capital in the namespace' => ['Petstore/pet'];
        yield 'capital in the name' => ['petstore/Pet'];
        yield 'underscore in the namespace' => ['my_plugin/pet'];
        yield 'underscore in the name' => ['petstore/pet_photo'];
        yield 'dot' => ['petstore/pet.name'];
        yield 'line feed at the end' => ["petstore/pet\n"];
        yield 'double hyphen' => ['petstore/pet--photo'];
        yield 'product of numbers' => ['petstore/1x2'];
    }

    #[Test]
    #[DataProvider('refusedCustomNames')]
    public function refusesACustomNameOutsideItsGrammar(string $name): void
    {
        self::assertFalse((new Names())->acceptsCustom($name));
    }

    #[Test]
    public function acceptsABuiltInNameOfOnePart(): void
    {
        self::assertTrue((new Names())->acceptsBuiltIn('post'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedBuiltInNames(): iterable
    {
        yield 'namespace' => ['acme/post'];
        yield 'outside the grammar' => ['po st'];
        yield 'refused sequence' => ['po--st'];
    }

    #[Test]
    #[DataProvider('refusedBuiltInNames')]
    public function refusesABuiltInNameOutsideItsGrammar(string $name): void
    {
        self::assertFalse((new Names())->acceptsBuiltIn($name));
    }

    #[Test]
    public function acceptsABuiltInAndACustomNameAndNoOther(): void
    {
        $names = new Names();

        self::assertTrue($names->accepts('post'));
        self::assertTrue($names->accepts('petstore/pet'));
        self::assertFalse($names->accepts('Petstore/pet'));
    }
}
