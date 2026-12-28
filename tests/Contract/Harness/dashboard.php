<?php

/**
 * loads the WordPress of a `Site` as a page of its dashboard does,
 * where a site is set up and its content is written,
 * with the functions of `content.php`
 */

declare(strict_types=1);

$_SERVER['HTTP_HOST'] = (string) getenv('ZMINNA_TESTS_HOST');
$_SERVER['REQUEST_URI'] = '/wp-admin/';

define('WP_ADMIN', true);
require __DIR__ . '/wp-config.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
require __DIR__ . '/content.php';
