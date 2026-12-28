<?php

/**
 * loads WordPress for the installation of a `Site`, whose database is empty
 */

declare(strict_types=1);

define('WP_INSTALLING', true);
require __DIR__ . '/wp-config.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';
