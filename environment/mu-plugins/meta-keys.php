<?php

/**
 * registers the meta key `status` of posts for the REST API:
 * the source `post` refuses the key otherwise
 */

declare(strict_types=1);

add_action('init', static function (): void {
    register_post_meta('post', 'status', [
        'type' => 'string',
        'single' => true,
        'show_in_rest' => true,
    ]);
});
