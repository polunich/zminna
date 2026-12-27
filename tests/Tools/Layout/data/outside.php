<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain;

use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\Platform;

final class Outside
{
    /** @var list<Platform> */
    private array $platforms = [];

    public function platform(): Platform
    {
        \add_filter('the_content', 'strlen');

        return new Platform();
    }
}
