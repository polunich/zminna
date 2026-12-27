<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Registry;

use Polunich\Zminna\Source\Application\Formatter;

/**
 * the hooks through which plugins and themes register sources and formatters
 * and change which formatters there are
 *
 * @internal
 */
interface RegistrationHooks
{
    /**
     * fires the action `zminna_register` with the registry.
     * what a listener throws passes on,
     * once the hooks that it interrupted are off the stack of WordPress
     */
    public function fireRegister(Registry $registry): void;

    /**
     * what the filter `zminna_formatters` returns
     * for the registered formatters
     *
     * @param list<Formatter> $formatters
     */
    public function formatters(array $formatters): mixed;
}
