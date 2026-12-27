<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Source\Application\Formatter;
use Polunich\Zminna\Source\Application\Source;

/**
 * what the listeners of the action `zminna_register` get
 * to register their sources and formatters with
 *
 * @api
 */
final readonly class Registry
{
    /**
     * @internal
     */
    public function __construct(private RegisteredEntries $registeredEntries) {}

    /**
     * registers the source under its name.
     * it is refused with a notice of `_doing_it_wrong()`:
     * outside the action, under a name already registered,
     * and under a name that is not `namespace/name`
     * of lowercase letters, digits and `-`,
     * or that holds a sequence no tag may hold.
     * a source whose `name()` throws is refused
     * with a warning of `wp_trigger_error()`
     */
    public function registerSource(Source $source): void
    {
        $this->registeredEntries->registerSource($source);
    }

    /**
     * registers the formatter under its name,
     * which may be the name of a source as well.
     * it is refused as a source is
     */
    public function registerFormatter(Formatter $formatter): void
    {
        $this->registeredEntries->registerFormatter($formatter);
    }
}
