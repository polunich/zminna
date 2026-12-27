<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure;

use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Domain\Source;
use Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain\Grammar;

const LIMIT = 1;

function helper(): void {}

class Platform implements Source
{
    public function grammar(): Grammar
    {
        return new Grammar();
    }
}
