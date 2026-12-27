<?php

/**
 * activates the plugin on the local network,
 * then has `LocalNetwork` write its sites and their posts
 */

declare(strict_types=1);

(static function (): void {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once __DIR__ . '/LocalNetwork.php';

    $activation = activate_plugin('zminna/zminna.php', '', true);

    if ($activation instanceof WP_Error) {
        throw new RuntimeException($activation->get_error_message());
    }

    $admin = get_user_by('login', 'admin');

    if (!$admin instanceof WP_User) {
        throw new RuntimeException('the network has no user "admin", the author of its posts.');
    }

    wp_set_current_user($admin->ID);
    $network = get_network();

    if (!$network instanceof WP_Network) {
        throw new RuntimeException('WordPress runs as a single site, not as a network.');
    }

    (new LocalNetwork($network, $admin))->fill();
})();
