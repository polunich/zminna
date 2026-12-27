<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Interactivity;

/**
 * the stores of the Interactivity API of WordPress,
 * whose state and configuration it prints for the scripts of blocks
 *
 * @internal
 */
interface InteractivityStores
{
    /**
     * whether a filter gives the data of every store
     * right before WordPress prints it
     */
    public function arePrintedThroughFilter(): bool;

    /**
     * the state and the configuration of the store of each namespace
     *
     * @param list<string> $storeNamespaces
     *
     * @return array{
     *     state: array<string, array<mixed>>,
     *     config: array<string, array<mixed>>,
     * }
     */
    public function data(array $storeNamespaces): array;

    /**
     * puts the data in place of that of the stores that it names
     *
     * @param array<mixed> $data as `data()` gives it
     */
    public function replaceData(array $data): void;
}
