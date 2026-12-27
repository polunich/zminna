<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TagDisplay;

use Polunich\Zminna\Replacement\Application\Hooks;
use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\HookCall\Destination;
use Polunich\Zminna\Replacement\Domain\TagDisplay;
use Polunich\Zminna\Shared\Application\RecursionGuard;

/**
 * decides what a text shows in place of its tags:
 * a request for the admin shows the tags that authors wrote,
 * and any other one the values, unless the site decides otherwise
 *
 * @internal
 */
final readonly class Policy
{
    private RecursionGuard $recursionGuard;

    public function __construct(
        private ServedRequest $servedRequest,
        private Hooks $hooks,
        private WrongUseReports $wrongUseReports,
    ) {
        $this->recursionGuard = new RecursionGuard();
    }

    /**
     * what a text shows that goes to the destination.
     * in a request for the admin a text that becomes a part of another one
     * is left undecided: code may keep it for the pages of the site,
     * as in a cache
     */
    public function tagDisplay(Destination $destination): TagDisplay
    {
        $isForTheAdmin = $this->servedRequest->isForTheAdmin();

        return match (true) {
            $this->filteredDecision(
                $isForTheAdmin && $destination->isShownByRequest(),
            ) => TagDisplay::Tags,
            $isForTheAdmin && $destination->isAnotherText()
                => TagDisplay::Undecided,
            default => TagDisplay::Values,
        };
    }

    /**
     * whether a text that is finished at once keeps its tags:
     * it waits for no text around it, so it is never left undecided
     */
    public function keepsTags(Destination $destination): bool
    {
        return $this->filteredDecision(
            $destination !== Destination::Elsewhere
                && $this->servedRequest->isForTheAdmin(),
        );
    }

    /**
     * whether the filter `zminna_keeps_tags` lets a text keep its tags.
     * a text that a callback of the filter shows follows the default
     */
    private function filteredDecision(bool $byDefault): bool
    {
        $keepsTags = $this->recursionGuard->call(
            'filter',
            fn(): mixed => $this->hooks->keepsTags($byDefault),
            static fn(): bool => $byDefault,
        );

        if (is_bool($keepsTags)) {
            return $keepsTags;
        }

        $this->wrongUseReports->report(
            __METHOD__,
            WrongUse::NonBooleanKeepsTags,
            get_debug_type($keepsTags),
        );

        return $byDefault;
    }
}
