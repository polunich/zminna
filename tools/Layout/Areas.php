<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tools\Layout;

/**
 * the areas of the package: each layer of each module is one,
 * the namespace `<root>\<module>\<layer>`.
 * the code of a layer names its own layer
 * and the layers that its layer may name,
 * in its own module and in the modules that its module may name;
 * of another module, only the public layers, unless the module is shared.
 * the code of the namespace of the package itself names every area
 */
final readonly class Areas
{
    /**
     * the namespaces of the areas, by module and then by layer
     *
     * @var list<string>
     */
    private array $areas;

    /**
     * by area, the other areas that its code may name
     *
     * @var array<string, list<string>>
     */
    private array $dependencies;

    /**
     * by area, its layer
     *
     * @var array<string, string>
     */
    private array $layers;

    /**
     * @param string $root the namespace of the package
     * @param array<string, list<string>> $modules by module,
     *        the other modules that its code may name
     * @param array<string, list<string>> $layers by layer,
     *        the other layers that its code may name
     * @param list<string> $publicLayers the layers
     *        that the code of another module may name
     * @param list<string> $sharedModules the modules that hold
     *        what the same layer of the others needs,
     *        so that every layer of them is public
     */
    public function __construct(
        private string $root,
        array $modules,
        array $layers,
        array $publicLayers,
        array $sharedModules,
    ) {
        $areas = [];
        $dependencies = [];
        $layerByArea = [];

        foreach ($modules as $module => $otherModules) {
            foreach ($layers as $layer => $otherLayers) {
                $area = $this->area($module, $layer);
                $areas[] = $area;
                $layerByArea[$area] = $layer;
                $dependencies[$area] = $this->areasIn($module, $otherLayers);
                $namedLayers = [$layer, ...$otherLayers];
                $publicOnes = array_intersect($namedLayers, $publicLayers);

                foreach ($otherModules as $otherModule) {
                    $isShared = in_array($otherModule, $sharedModules, true);
                    array_push($dependencies[$area], ...$this->areasIn(
                        $otherModule,
                        $isShared ? $namedLayers : $publicOnes,
                    ));
                }
            }
        }

        $this->areas = $areas;
        $this->dependencies = $dependencies;
        $this->layers = $layerByArea;
    }

    /**
     * whether the name lies in the namespace of the package,
     * in an area or outside every one
     */
    public function holds(string $name): bool
    {
        return str_starts_with($name, $this->root . '\\');
    }

    /**
     * the area of the code in the namespace: the area that holds it,
     * the namespace of the package itself, or null for a namespace in no area
     */
    public function areaOf(string $namespace): ?string
    {
        if ($namespace === $this->root) {
            return $this->root;
        }

        foreach ($this->areas as $area) {
            if (
                $namespace === $area
                || str_starts_with($namespace, $area . '\\')
            ) {
                return $area;
            }
        }

        return null;
    }

    /**
     * the area of what the name names: of a namespace that it imports,
     * or of the namespace of a class, function or constant
     */
    public function areaOfName(string $name): ?string
    {
        $last = strrpos($name, '\\');

        return $this->areaOf($name)
            ?? $this->areaOf($last === false ? '' : substr($name, 0, $last));
    }

    /**
     * the layer of the area, or null for the namespace of the package itself
     */
    public function layerOf(string $area): ?string
    {
        return $this->layers[$area] ?? null;
    }

    /**
     * whether the code of the area may name what lies in the other area
     */
    public function allows(string $area, string $other): bool
    {
        return $area === $other
            || $area === $this->root
            || in_array($other, $this->dependencies[$area] ?? [], true);
    }

    /**
     * where the area lies, as a message says it:
     * in the area, by its namespace within the package, or at the root
     */
    public function place(string $area): string
    {
        return $area === $this->root
            ? 'at the root'
            : 'in ' . $this->label($area);
    }

    /**
     * the areas that the code of the area may name, as a message lists them
     */
    public function allowedAreasOf(string $area): string
    {
        $allowed = array_map(
            $this->label(...),
            $this->dependencies[$area] ?? [],
        );

        return $allowed === [] ? 'no other area' : implode(', ', $allowed);
    }

    /**
     * the name of the area as the layout names it:
     * its namespace within the package, or the root
     */
    public function label(string $area): string
    {
        return $area === $this->root
            ? 'the root'
            : substr($area, strlen($this->root) + 1);
    }

    /**
     * @param array<string> $layers
     *
     * @return list<string>
     */
    private function areasIn(string $module, array $layers): array
    {
        return array_values(array_map(
            fn(string $layer): string => $this->area($module, $layer),
            $layers,
        ));
    }

    private function area(string $module, string $layer): string
    {
        return $this->root . '\\' . $module . '\\' . $layer;
    }
}
