<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data;

use Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain\Grammar;

final class Loader
{
    public function load(): object
    {
        new \Polunich\Zminna\Tests\Tools\Layout\Data\Elsewhere\Thing();

        return new Grammar();
    }
}
