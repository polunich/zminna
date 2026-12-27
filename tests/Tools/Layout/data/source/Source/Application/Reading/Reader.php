<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Application\Reading;

use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Application\Registry\Registry;
use Polunich\Zminna\Tests\Tools\Layout\Data\Source\Application\Search\Search;

final class Reader
{
    public ?Search $search = null;

    public function __construct(public Registry $registry) {}
}
