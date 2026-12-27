<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Replacement\Application\Interactivity;

use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityStores;

/**
 * keeps the data of the stores in memory
 * and merges what it is given into it, as WordPress does
 */
final class InteractivityStoresFake implements InteractivityStores
{
    public bool $arePrintedThroughFilter = true;

    /**
     * @var array{
     *     state: array<string, array<mixed>>,
     *     config: array<string, array<mixed>>,
     * }
     */
    public array $data = ['state' => [], 'config' => []];

    /**
     * the stores of each read
     *
     * @var list<list<string>>
     */
    public array $readStores = [];

    public function arePrintedThroughFilter(): bool
    {
        return $this->arePrintedThroughFilter;
    }

    public function data(array $storeNamespaces): array
    {
        $this->readStores[] = $storeNamespaces;
        $data = ['state' => [], 'config' => []];

        foreach ($storeNamespaces as $storeNamespace) {
            $data['state'][$storeNamespace]
                = $this->data['state'][$storeNamespace] ?? [];
            $data['config'][$storeNamespace]
                = $this->data['config'][$storeNamespace] ?? [];
        }

        return $data;
    }

    public function replaceData(array $data): void
    {
        foreach (['state', 'config'] as $part) {
            $stores = $data[$part] ?? [];

            foreach (is_array($stores) ? $stores : [] as $store => $storeData) {
                if (is_array($storeData)) {
                    $name = (string) $store;
                    $this->data[$part][$name] = array_replace_recursive(
                        $this->data[$part][$name] ?? [],
                        $storeData,
                    );
                }
            }
        }
    }
}
