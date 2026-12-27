<?php

/**
 * registers the source `petstore/pet` of the local site
 * over the Petstore of `environment/compose.yaml`.
 * WordPress includes a must-use plugin before a plugin,
 * and the interface `Source` loads with the plugin,
 * so the class of the source sits in a folder that WordPress does not include,
 * and the action reads it
 */

declare(strict_types=1);

use Polunich\Zminna\Source\Application\Registry\Registry;

add_action(
    'zminna_register',
    static function (Registry $registry): void {
        require_once __DIR__ . '/petstore/PetSource.php';
        $registry->registerSource(
            new PetSource('http://petstore:8080/api/v3'),
        );
    },
);
