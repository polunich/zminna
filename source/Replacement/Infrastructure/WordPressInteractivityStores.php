<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure;

use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityStores;
use Polunich\Zminna\Replacement\Application\Interactivity\StorePart;

/**
 * reads and writes the stores through the functions of WordPress,
 * which merge what they are given into what a store holds
 *
 * @internal
 */
final readonly class WordPressInteractivityStores implements InteractivityStores
{
    /**
     * by the method that the API of WordPress answers the filter with,
     * which it has since WordPress 6.7
     */
    public function arePrintedThroughFilter(): bool
    {
        // @phpstan-ignore function.impossibleType (the stubs are of 6.5)
        return method_exists(
            \WP_Interactivity_API::class,
            'filter_script_module_interactivity_data',
        );
    }

    public function data(array $storeNamespaces): array
    {
        $states = [];
        $configurations = [];

        foreach ($storeNamespaces as $storeNamespace) {
            $states[$storeNamespace] = wp_interactivity_state($storeNamespace);
            $configurations[$storeNamespace]
                = wp_interactivity_config($storeNamespace);
        }

        return [
            StorePart::State->value => $states,
            StorePart::Config->value => $configurations,
        ];
    }

    public function replaceData(array $data): void
    {
        $functions = [
            StorePart::State->value => wp_interactivity_state(...),
            StorePart::Config->value => wp_interactivity_config(...),
        ];

        foreach ($functions as $part => $function) {
            $stores = $data[$part] ?? null;

            foreach (is_array($stores) ? $stores : [] as $store => $storeData) {
                if (is_array($storeData)) {
                    $function((string) $store, $storeData);
                }
            }
        }
    }
}
