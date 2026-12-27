<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application\Report;

/**
 * a failure of what lies outside the code that meets it,
 * as a source of a plugin, the data of PHP or WordPress itself:
 * a case of the enumeration of the module that meets it
 *
 * @internal
 */
interface Failure extends \UnitEnum
{
    /**
     * whether the values show all the same, in a plainer form:
     * the report is a notice then, and a warning otherwise
     */
    public function allowsValues(): bool;
}
