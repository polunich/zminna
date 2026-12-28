<?php

/**
 * the script by which the web server of PHP answers each request to a `Site`.
 * it stands in for `index.php` of WordPress,
 * which would look for the configuration beside itself, in `vendor/`
 */

declare(strict_types=1);

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

define('WP_USE_THEMES', true);
require __DIR__ . '/wp-config.php';
wp();
require ABSPATH . 'wp-includes/template-loader.php';
