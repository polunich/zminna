<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Domain;

use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\Platform;
use Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain\Grammar;

interface Source extends \Countable {}

final class Crossing
{
    /** @return Platform */
    public function cross(Grammar $grammar): object
    {
        new \Polunich\Zminna\Tests\Tools\Layout\Data\CompositionRoot();
        \Polunich\Zminna\Tests\Tools\Layout\Data\Elsewhere\Thing::class;
        \Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\helper();

        return \Polunich\Zminna\Tests\Tools\Layout\Data\Source\Infrastructure\LIMIT;
    }
}
