<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Source\Domain\Description\Search;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Zminna;

/**
 * one thing has one name in a tag, on the service and on its routes,
 * so that whoever knows it from one of them knows it on the others
 *
 * @phpstan-type JsonObject array<array-key, mixed>
 */
final class RestApiTest extends TestCase
{
    private const CONTRACT = __DIR__ . '/../../documentation/openapi.json';

    /**
     * the objects of the service that a route takes as their parts
     */
    private const INPUT_OBJECTS = [Search::class];

    #[Test]
    public function namesTheInputOfEachRouteAsTheServiceDoes(): void
    {
        $service = [];

        foreach ((new \ReflectionClass(Zminna::class))->getMethods() as $method) {
            $service[$method->getName()] = self::parameters($method);
        }

        $routes = array_map(self::input(...), self::operations());
        ksort($service);
        ksort($routes);

        self::assertSame($service, $routes);
    }

    /**
     * an editor writes a tag again from the parts of the one that it found
     */
    #[Test]
    public function writesATagOfThePartsThatATagGives(): void
    {
        $parts = [];

        foreach ((new \ReflectionClass(Tag::class))->getMethods() as $method) {
            if (!$method->isConstructor() && $method->getName() !== 'text') {
                $parts[] = $method->getName();
            }
        }

        $written = self::parameters(
            new \ReflectionMethod(Zminna::class, 'tagText'),
        );
        sort($parts);
        sort($written);

        self::assertSame($parts, $written);
    }

    #[Test]
    public function givesATagUnderTheNamesOfItsParts(): void
    {
        $parts = [];

        foreach ((new \ReflectionClass(Tag::class))->getMethods() as $method) {
            if (!$method->isConstructor()) {
                $parts[] = $method->getName();
            }
        }

        $members = array_keys(self::at(
            self::operations()['findTags'],
            'responses',
            '200',
            'content',
            'application/vnd.api+json',
            'schema',
            'properties',
            'meta',
            'properties',
            'findings',
            'items',
            'properties',
            'tag',
            'properties',
        ));

        self::assertSame($parts, $members);
    }

    /**
     * the names of the parameters of the method,
     * those of the constructor in place of an input object
     *
     * @return list<string>
     */
    private static function parameters(\ReflectionMethod $method): array
    {
        $names = [];

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $class = $type instanceof \ReflectionNamedType
                ? $type->getName()
                : '';

            if (in_array($class, self::INPUT_OBJECTS, true)) {
                $constructor = new \ReflectionMethod($class, '__construct');
                array_push($names, ...self::parameters($constructor));
            } else {
                $names[] = $parameter->getName();
            }
        }

        return $names;
    }

    /**
     * the names of the members of the input of a route:
     * of its query parameter, or of `meta` of its body.
     * a query parameter beside that one stands under its own name
     *
     * @param JsonObject $operation
     *
     * @return list<array-key>
     */
    private static function input(array $operation): array
    {
        $names = array_keys(self::at(
            $operation,
            'requestBody',
            'content',
            'application/vnd.api+json',
            'schema',
            'properties',
            'meta',
            'properties',
        ));

        foreach (self::at($operation, 'parameters') as $parameter) {
            self::assertIsArray($parameter);

            if ($parameter['in'] !== 'query') {
                continue;
            }

            self::assertIsString($parameter['name']);

            if ($parameter['name'] === 'operationInput') {
                $members = self::at($parameter, 'schema', 'properties');
                array_push($names, ...array_keys($members));
            } else {
                $names[] = $parameter['name'];
            }
        }

        return $names;
    }

    /**
     * the operations of the contract by the methods that they mirror
     *
     * @return array<string, JsonObject>
     */
    private static function operations(): array
    {
        $contract = json_decode(
            (string) file_get_contents(self::CONTRACT),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        self::assertIsArray($contract);
        $operations = [];

        foreach (self::at($contract, 'paths') as $path) {
            self::assertIsArray($path);

            foreach ($path as $operation) {
                if (is_array($operation) && isset($operation['operationId'])) {
                    self::assertIsString($operation['operationId']);
                    $operations[$operation['operationId']] = $operation;
                }
            }
        }

        return $operations;
    }

    /**
     * the object or the list at the path; an empty one where it ends early
     *
     * @param JsonObject $value
     *
     * @return JsonObject
     */
    private static function at(array $value, string ...$path): array
    {
        foreach ($path as $key) {
            $value = $value[$key] ?? [];
            self::assertIsArray($value);
        }

        return $value;
    }
}
