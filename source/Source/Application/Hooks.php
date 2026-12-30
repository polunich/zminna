<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application;

use Polunich\Zminna\Locale\Domain\PageLocale;
use Polunich\Zminna\Source\Domain\Lookup\ArgumentSet;

/**
 * the hooks through which plugins and themes change what is read
 * and learn of changed values
 *
 * @internal
 */
interface Hooks
{
    /**
     * what the filter `zminna_value_text` returns for the text of a value
     *
     * @param string $valueText the text that the source
     *        or the formatter gave
     * @param string|object $value the value that the source gave
     */
    public function valueText(
        string $valueText,
        string|object $value,
        string $source,
        ArgumentSet $argumentSet,
        PageLocale $pageLocale,
    ): mixed;

    /**
     * what the filter `zminna_request_data` returns for the query parameters
     *
     * @param array<string, string> $queryParameters
     */
    public function requestData(array $queryParameters): mixed;

    /**
     * fires the action `zminna_values_changed` with the source
     * and the argument sets that changed,
     * or null for every value of the source
     *
     * @param non-empty-list<ArgumentSet>|null $argumentSets
     */
    public function fireValuesChanged(
        string $source,
        ?array $argumentSets,
    ): void;
}
