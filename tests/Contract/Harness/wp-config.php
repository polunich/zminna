<?php

/**
 * loads the WordPress of a `Site`:
 * its address has the host of `ZMINNA_TESTS_HOST`,
 * its content lies in the directory of `ZMINNA_TESTS_CONTENT`,
 * and its tables in the database of `ZMINNA_TESTS_DB_NAME`.
 * it calls no server but its own database:
 * a stand-in answers for each translation service
 */

declare(strict_types=1);

require __DIR__ . '/../../Integration/Harness/wp-tests-config.php';

define('WP_HOME', 'http://' . getenv('ZMINNA_TESTS_HOST'));
define('WP_SITEURL', WP_HOME);
define('WP_CONTENT_DIR', (string) getenv('ZMINNA_TESTS_CONTENT'));
define('WP_DEFAULT_THEME', 'theme');
define('WP_DEBUG_DISPLAY', false);
define('WP_DEBUG_LOG', WP_CONTENT_DIR . '/debug.log');
define('WP_DISABLE_FATAL_ERROR_HANDLER', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('DISABLE_WP_CRON', true);

require ABSPATH . 'wp-settings.php';
