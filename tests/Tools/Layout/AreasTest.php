<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Polunich\Zminna\Tools\Layout\Areas;

/**
 * the areas of a package with the module `Source` above `Tag`
 * and above the shared module `Shared`,
 * and with the layers of `phpstan.dist.neon`,
 * of which the domain and the application are public
 */
final class AreasTest extends TestCase
{
    private const ROOT = 'Acme';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function allowedAreas(): iterable
    {
        yield 'its own area' => ['Source\Domain', 'Source\Domain'];
        yield 'a lower layer of its module' => [
            'Source\Application',
            'Source\Domain',
        ];
        yield 'each lower layer of its module' => [
            'Source\Infrastructure',
            'Source\Application',
        ];
        yield 'its layer of a lower module' => [
            'Source\Application',
            'Tag\Application',
        ];
        yield 'a lower layer of a lower module' => [
            'Source\Presentation',
            'Tag\Domain',
        ];
        yield 'its layer of a shared module, though not public' => [
            'Source\Infrastructure',
            'Shared\Infrastructure',
        ];
        yield 'the root, every area' => ['', 'Source\Infrastructure'];
    }

    #[Test]
    #[DataProvider('allowedAreas')]
    public function allowsTheAreasThatALayerMayName(
        string $area,
        string $other,
    ): void {
        self::assertTrue(
            self::areas()->allows(self::area($area), self::area($other)),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedAreas(): iterable
    {
        yield 'a higher layer of its module' => [
            'Source\Domain',
            'Source\Application',
        ];
        yield 'a layer beside it in its module' => [
            'Source\Presentation',
            'Source\Infrastructure',
        ];
        yield 'a higher layer of a lower module' => [
            'Source\Domain',
            'Tag\Application',
        ];
        yield 'its layer of a lower module, not public' => [
            'Source\Infrastructure',
            'Tag\Infrastructure',
        ];
        yield 'a layer beside it in a shared module' => [
            'Source\Presentation',
            'Shared\Infrastructure',
        ];
        yield 'its layer of a higher module' => [
            'Tag\Domain',
            'Source\Domain',
        ];
        yield 'the root' => ['Source\Infrastructure', ''];
    }

    #[Test]
    #[DataProvider('refusedAreas')]
    public function refusesTheAreasThatALayerMayNotName(
        string $area,
        string $other,
    ): void {
        self::assertFalse(
            self::areas()->allows(self::area($area), self::area($other)),
        );
    }

    #[Test]
    public function listsTheAreasThatALayerMayNameByModuleThenByLayer(): void
    {
        $area = self::area('Source\Infrastructure');

        self::assertSame(
            'Source\Application, Source\Domain, Shared\Infrastructure,'
                . ' Shared\Application, Shared\Domain, Tag\Application,'
                . ' Tag\Domain',
            self::areas()->allowedAreasOf($area),
        );
    }

    /**
     * @return iterable<string, array{string, ?string, ?string}>
     */
    public static function namespaces(): iterable
    {
        yield 'a layer' => ['Source\Domain', 'Source\Domain', 'Domain'];
        yield 'a namespace inside a layer' => [
            'Source\Domain\Values',
            'Source\Domain',
            'Domain',
        ];
        yield 'the root' => ['', '', null];
        yield 'a module' => ['Source', null, null];
        yield 'a namespace in no module' => ['Elsewhere\Domain', null, null];
        yield 'a namespace that begins like a layer' => [
            'Source\DomainEvents',
            null,
            null,
        ];
    }

    #[Test]
    #[DataProvider('namespaces')]
    public function placesANamespaceInTheAreaOfItsLayer(
        string $namespace,
        ?string $area,
        ?string $layer,
    ): void {
        $areas = self::areas();
        $found = $areas->areaOf(self::area($namespace));

        self::assertSame(
            [$area === null ? null : self::area($area), $layer],
            [$found, $found === null ? null : $areas->layerOf($found)],
        );
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function names(): iterable
    {
        yield 'a class of an area' => ['Acme\Source\Domain\Source', true];
        yield 'a class of the root' => ['Acme\Plugin', true];
        yield 'a class of a package whose name starts as its own' => [
            'AcmeTools\Source\Domain\Source',
            false,
        ];
        yield 'a class of another package' => ['Other\Source', false];
    }

    #[Test]
    #[DataProvider('names')]
    public function holdsTheNamesOfThePackage(string $name, bool $isHeld): void
    {
        self::assertSame($isHeld, self::areas()->holds($name));
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function namesInAreas(): iterable
    {
        yield 'a class of a layer' => [
            'Source\Domain\Source',
            'Source\Domain',
        ];
        yield 'a class of a namespace inside a layer' => [
            'Source\Domain\Values\Money',
            'Source\Domain',
        ];
        yield 'the namespace of a layer' => [
            'Source\Domain',
            'Source\Domain',
        ];
        yield 'a class of the root' => ['Plugin', ''];
        yield 'a class of a module' => ['Source\Source', null];
    }

    #[Test]
    #[DataProvider('namesInAreas')]
    public function placesANameInTheAreaOfItsNamespace(
        string $name,
        ?string $area,
    ): void {
        self::assertSame(
            $area === null ? null : self::area($area),
            self::areas()->areaOfName(self::area($name)),
        );
    }

    private static function areas(): Areas
    {
        return new Areas(
            self::ROOT,
            ['Shared' => [], 'Tag' => [], 'Source' => ['Shared', 'Tag']],
            [
                'Domain' => [],
                'Application' => ['Domain'],
                'Presentation' => ['Application', 'Domain'],
                'Infrastructure' => ['Application', 'Domain'],
            ],
            ['Domain', 'Application'],
            ['Shared'],
        );
    }

    /**
     * the full name of the namespace, which is given within the package,
     * or the root for an empty one
     */
    private static function area(string $namespace): string
    {
        return $namespace === '' ? self::ROOT : self::ROOT . '\\' . $namespace;
    }
}
