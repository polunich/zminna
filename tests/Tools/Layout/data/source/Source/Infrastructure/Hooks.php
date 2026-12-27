<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure;

final class Hooks
{
    public function add(\WP_Post $post): void
    {
        add_filter('the_content', 'strlen');
        echo \ABSPATH;
    }
}
