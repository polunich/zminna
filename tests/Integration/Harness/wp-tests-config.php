<?php

/**
 * the site that the test library of WordPress installs
 * before the suite `integration` runs, on the database
 * that the environment names (`environment/compose.yaml`).
 * every run drops and installs the tables under the prefix again
 */

declare(strict_types=1);

$setting = static function (string $name, string $default): string {
    $value = getenv($name);

    return is_string($value) && $value !== '' ? $value : $default;
};

define('ABSPATH', dirname(__DIR__, 3) . '/vendor/roots/wordpress-no-content/');

define('DB_NAME', $setting('ZMINNA_TESTS_DB_NAME', 'wordpress_tests'));
define('DB_USER', $setting('ZMINNA_TESTS_DB_USER', 'root'));
define('DB_PASSWORD', $setting('ZMINNA_TESTS_DB_PASSWORD', 'root'));
define('DB_HOST', $setting('ZMINNA_TESTS_DB_HOST', '127.0.0.1'));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

define('WP_TESTS_DOMAIN', 'example.org');
define('WP_TESTS_EMAIL', 'admin@example.org');
define('WP_TESTS_TITLE', 'zminna tests');
define('WP_PHP_BINARY', PHP_BINARY);
define('WP_DEBUG', true);

$table_prefix = 'wptests_';
