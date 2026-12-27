<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Domain;

final class Repeated
{
    public function repeat(object $value): bool
    {
        \add_filter('the_title', 'strlen') . \add_filter('the_content', 'strlen');

        return $value instanceof \Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\Platform || new \Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\Platform() === $value;
    }
}
