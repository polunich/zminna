<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Names\Data\Outside;

/** @return \Polunich\Zminna\Tests\Tools\Names\Data\Named\Port */
function outside(): object
{
    return new \stdClass();
}

trait Outside {}
