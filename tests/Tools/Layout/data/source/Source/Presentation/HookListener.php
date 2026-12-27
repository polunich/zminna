<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Presentation;

use function add_filter as listen;

final class HookListener
{
    public function addHooks(): void
    {
        HookAdder::add('the_content', 'strlen');
        listen('the_content', 'strlen');
        \Add_Filter('the_title', add_filter(...));
        remove_filter('the_content', 'strlen');
    }
}
