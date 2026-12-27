<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Presentation;

final class HookAdder
{
    public static function add(string $hook, callable $callback): void
    {
        add_filter($hook, $callback);
    }
}
