<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Data\First {
    final class Neighbor
    {
        public function port(): \Polunich\Zminna\Tests\Tools\Names\Data\Named\Port
        {
            throw new \LogicException();
        }
    }
}

namespace Polunich\Zminna\Tests\Tools\Names\Data\Second {
    final class Neighbor
    {
        public function box(): \Polunich\Zminna\Tests\Tools\Names\Data\Named\Box
        {
            return new \Polunich\Zminna\Tests\Tools\Names\Data\Named\Box();
        }
    }
}

namespace {
    function names_global_block(): \Polunich\Zminna\Tests\Tools\Names\Data\Named\Port
    {
        throw new \LogicException();
    }
}
