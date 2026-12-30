<?php

/**
 * plugin name: Zminna
 * description: replaces tags in the text of posts with values stored elsewhere.
 * version: 1.0.0-rc.2
 * requires at least: 6.5
 * requires PHP: 8.3
 * license: GPL-2.0-or-later
 * license URI: https://www.gnu.org/licenses/gpl-2.0.html
 * text domain: zminna
 *
 * Copyright (C) 2026 The zminna authors
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// a second active copy of the plugin, in another directory, returns here:
// it would add every hook again and declare `zminna()` twice.
// every class then comes from the files of the first copy
if (class_exists(Polunich\Zminna\CompositionRoot::class, false)) {
    return;
}

// the package carries the autoloader of Composer,
// built without the packages of development
// (`environment/install-dependencies.sh`).
// the functions come from the main file, not from the autoloader,
// which a site that installs its plugins with Composer loads
// whether the plugin is active or not
require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/functions.php';

(new Polunich\Zminna\CompositionRoot())->compose();
