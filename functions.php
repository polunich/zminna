<?php

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * the service, whose methods are the operations
 * for the code of plugins and themes.
 * the function exists only while the plugin that declares it is active,
 * so a plugin or a theme checks for it with `function_exists( 'zminna' )`
 */
function zminna(): Polunich\Zminna\Zminna
{
    return Polunich\Zminna\CompositionRoot::zminna();
}
