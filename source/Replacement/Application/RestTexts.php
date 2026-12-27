<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application;

use Polunich\Zminna\Replacement\Application\Report\WrongUse;
use Polunich\Zminna\Replacement\Application\Report\WrongUseReports;
use Polunich\Zminna\Replacement\Domain\RouteTexts;

/**
 * the texts of the responses of the REST API whose tags are replaced.
 * a site names them, route by route, through the filter `zminna_rest_texts`,
 * and none is named by default:
 * a response holds strings that are no text, such as an address
 *
 * @internal
 */
final readonly class RestTexts
{
    public function __construct(
        private Hooks $hooks,
        private WrongUseReports $wrongUseReports,
    ) {}

    /**
     * reads the texts from the filter, several of one route among them.
     * an answer that is no array names none,
     * and an entry that is no `RouteTexts` is left out
     *
     * @return list<RouteTexts>
     */
    public function read(): array
    {
        $filtered = $this->hooks->restTexts();

        if (!is_array($filtered)) {
            $this->wrongUseReports->report(
                __METHOD__,
                WrongUse::NonArrayRestTexts,
                get_debug_type($filtered),
            );

            return [];
        }

        $restTexts = [];

        foreach ($filtered as $routeTexts) {
            if ($routeTexts instanceof RouteTexts) {
                $restTexts[] = $routeTexts;
            } else {
                $this->wrongUseReports->report(
                    __METHOD__,
                    WrongUse::InvalidRestTextsEntry,
                    get_debug_type($routeTexts),
                );
            }
        }

        return $restTexts;
    }
}
