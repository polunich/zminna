<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Presentation;

use Acme\Library\Response;
use Acme\LibraryOfOthers\Request;

final class Handler
{
    public function add(\WP_Post $post, Request $request): Response
    {
        add_filter('the_content', 'strlen');

        return new Response(get_post($post->ID), $request);
    }

    public function type(): object
    {
        return new \WP_Post_Type('post');
    }
}
