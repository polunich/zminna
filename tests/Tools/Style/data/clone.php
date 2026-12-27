<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style\Data;

final class Cloning
{
    public function cases(\stdClass $a, Cloning $b): void
    {
        $c = clone($a);
        $c = CLONE($a);
        $c = clone($b->inner());
        $c = clone $a;
        $c = clone ($a);
        $c = clone
            $a;
        $c = clone($b)->inner();
        $c = clone(($a));
        $c = clone(
            $a
        );
    }

    public function inner(): \stdClass
    {
        return new \stdClass();
    }
}
