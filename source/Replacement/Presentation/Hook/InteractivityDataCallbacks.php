<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Presentation\Hook;

use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityStores;
use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityTexts;
use Polunich\Zminna\Replacement\Application\Interactivity\ReplacePlaceholdersInInteractivityData;
use Polunich\Zminna\Shared\Presentation\Hook\GuardedCallback;

/**
 * replaces the placeholders in the data of the Interactivity API
 * when WordPress prints it for the scripts of blocks:
 * a block copies a text of the post there
 *
 * @internal
 */
final readonly class InteractivityDataCallbacks
{
    public function __construct(
        private ReplacePlaceholdersInInteractivityData $replacePlaceholdersInInteractivityData,
        private InteractivityStores $interactivityStores,
        private InteractivityTexts $interactivityTexts,
    ) {}

    public function addHooks(): void
    {
        if ($this->interactivityStores->arePrintedThroughFilter()) {
            GuardedCallback::add(
                'script_module_data_@wordpress/interactivity',
                $this->replaced(...),
                PHP_INT_MAX,
            );

            return;
        }

        // WordPress prints the data at the default priority
        GuardedCallback::add('wp_footer', $this->replaceInStores(...), 9);
    }

    private function replaced(mixed $data): mixed
    {
        return is_array($data)
            ? ($this->replacePlaceholdersInInteractivityData)($data)
            : $data;
    }

    /**
     * replaces the placeholders in the stores that `InteractivityTexts` names:
     * without the filter WordPress gives the data of a store by its name alone
     */
    private function replaceInStores(): void
    {
        $this->interactivityStores->replaceData(
            ($this->replacePlaceholdersInInteractivityData)(
                $this->interactivityStores
                    ->data(array_keys($this->interactivityTexts->queries())),
            ),
        );
    }
}
