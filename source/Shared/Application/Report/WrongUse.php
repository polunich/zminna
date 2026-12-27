<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Application\Report;

/**
 * a wrong use of the public API,
 * a case of the enumeration of the module whose use cases note it
 *
 * @internal
 */
interface WrongUse extends \UnitEnum
{
    /**
     * the word that tells the wrong use to a program,
     * as its message tells it to a person
     */
    public function code(): string;
}
