<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

/**
 * a source or a formatter as the registry asks it for its name,
 * which the code of a plugin or a theme gives and which may throw
 *
 * @internal
 */
interface Named
{
    public function name(): string;

    /**
     * the type of the code that gives the name, by which a report names it
     */
    public function type(): string;
}
