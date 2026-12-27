<?php

/**
 * the bootstrap of the suite `integration`,
 * which PHPUnit loads after the autoloader of Composer:
 * the test library of WordPress installs the site of `wp-tests-config.php`,
 * as a network when `WP_MULTISITE` is `1`, and loads WordPress.
 *
 * a test that runs in a process of its own loads it again,
 * in a process that inherits the environment.
 * the test library installs the site again there,
 * dropping and creating the tables that this process uses,
 * unless `WP_TESTS_SKIP_INSTALL` is `1`:
 * PHPUnit 12 does not set the global `__PHPUNIT_BOOTSTRAP`
 * by which the library knows such a process
 */

declare(strict_types=1);

putenv('WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php');

require_once (string) getenv('WP_PHPUNIT__DIR') . '/includes/bootstrap.php';

// the tests build the objects themselves, without the main file,
// which loads the function `zminna()`
require_once dirname(__DIR__, 3) . '/functions.php';

putenv('WP_TESTS_SKIP_INSTALL=1');
