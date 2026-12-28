<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Integration\Locale\Infrastructure\PluginFunction;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\StaticProperty;

final class StaticPropertyTest extends TestCase
{
    #[Test]
    public function readsAndSetsAPrivateProperty(): void
    {
        $plugin = new class {
            private static string $state = 'loaded';

            public static function state(): string
            {
                return self::$state;
            }
        };
        $property = new StaticProperty($plugin::class, 'state');

        self::assertTrue($property->exists());
        self::assertSame('loaded', $property->value());

        $property->setValue('replaced');

        self::assertSame('replaced', $plugin::state());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function absentProperties(): iterable
    {
        $plugin = new class {
            public string $state = 'loaded';
        };

        yield 'class that is not loaded' => ['Acme\\Absent', 'state'];
        yield 'class without the property' => [$plugin::class, 'other'];
        yield 'property of each object' => [$plugin::class, 'state'];
    }

    #[Test]
    #[DataProvider('absentProperties')]
    public function hasNoValueWhereTheClassDeclaresNoSuchProperty(
        string $className,
        string $name,
    ): void {
        $property = new StaticProperty($className, $name);
        $property->setValue('other');

        self::assertFalse($property->exists());
        self::assertNull($property->value());
    }
}
