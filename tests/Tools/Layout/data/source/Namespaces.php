<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain {
    final class Neighbor
    {
        public function source(): \Polunich\Zminna\Tests\Tools\Layout\Data\Source\Domain\Source
        {
            throw new \LogicException();
        }
    }
}

namespace Polunich\Zminna\Tests\Tools\Layout\Data\Source\Domain {
    final class Neighbor
    {
        public function grammar(): \Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain\Grammar
        {
            return new \Polunich\Zminna\Tests\Tools\Layout\Data\Tag\Domain\Grammar();
        }
    }
}
