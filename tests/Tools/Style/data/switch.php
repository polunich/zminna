<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style\Data;

final class Switching
{
    public function conditions(int $a, int $b): void
    {
        switch (true) {
            case (
                $a === 10
                && $b === 20
            ):
                break;
            case ($a === 1
                && $b === 2
            ):
                break;
            case $a === 3
                && $b === 4:
                break;
            case ($a === 5
                && $b === 6):
                break;
            case (
                $a === 7
                && $b === 8
            ) :
                break;
            case (
                $a === 9
                && $b === 10
                ):
                break;
            case (
                $a === 11
                && $b === 12
            ): // a comment
                break;
            case  (
                $a === 13
                && $b === 14
            ):
                break;
            case ($a === 15):
                break;
            case $a === 16:
                break;
        }
    }

    public function lastBreaks(int $a): void
    {
        switch ($a) {
            case 1:
                $a++;
                // no break
            case 2:
                $a++;
                break;
        }
    }

    public function lastFallsThrough(int $a): void
    {
        switch ($a) {
            case 1:
                break;
            default:
                $a++;
        }
    }

    public function lastIsEmpty(int $a): void
    {
        switch ($a) {
            case 1:
                $a++;
                break;
            case 2:
        }
    }

    public function noCase(int $a): void
    {
        switch ($a) {
        }
    }

    public function leaves(int $a): int
    {
        while (true) {
            switch ($a) {
                case 1:
                    continue 2;
            }
            switch ($a) {
                case 2:
                    return 1;
            }
            switch ($a) {
                case 3:
                    throw new \RuntimeException();
            }
            switch ($a) {
                case 4:
                    exit(1);
            }
            switch ($a) {
                case 5:
                    goto end;
            }
            switch ($a) {
                case 6:
                    $a++;
                    break;
                    // a comment after the break
            }
            switch ($a) {
                case 7:
                    $this->stop();
            }
            switch ($a) {
                case 8:
                    $this->go();
            }
        }
        end:
        return 0;
    }

    public function branches(int $a): int
    {
        switch ($a) {
            case 1:
                if ($a > 0) {
                    return 1;
                } elseif ($a < 0) {
                    return 2;
                } else {
                    return 3;
                }
        }
        switch ($a) {
            case 2:
                if ($a > 0) {
                    return 1;
                } elseif ($a < 0) {
                    $a++;
                } else {
                    return 3;
                }
        }
        switch ($a) {
            case 3:
                if ($a > 0) {
                    return 1;
                }
        }
        switch ($a) {
            case 4:
                try {
                    return 1;
                } catch (\RuntimeException) {
                    return 2;
                }
        }
        switch ($a) {
            case 5:
                try {
                    return 1;
                } catch (\RuntimeException) {
                    $a++;
                }
        }
        switch ($a) {
            case 6:
                try {
                    $a++;
                } finally {
                    return 3;
                }
        }
        switch ($a) {
            case 7:
                {
                    return 4;
                }
        }
        switch ($a) {
            case 8:
                {
                    $a++;
                }
        }
        switch ($a) {
            case 9:
                try {
                    return 1;
                } catch (\RuntimeException) {
                }
        }

        return $a;
    }

    public function lines(mixed $a): void
    {
        switch ($a) {
            case 1: $a++;
                break;
            case 2: // a comment
                break;
            case 3: /* a comment */
                break;
            case 4: case 5:
                break;
            case 6:;
                break;
            /* a comment */ case 7:
                break;
            case 8 /** a comment */ :
                break;
            case /* a comment */ 9:
                break;
            case $a > 0 ? 10 : 11:
                break;
            case $a > 0 ? 12 : 13: $a++;
                break;
            case \DateTimeInterface::ATOM:
                break;
            case ((14)):
                break;
            case match ($a) { default => 15 }:
                break;
            case 'a:b':
                break;
            case 17;
                break;
            /* a comment */ case (
                $a === 16
            ):
                break;
            case (
                18 // a comment
            ):
                break;
            case (
                19
            ): $a++;
                break;
            case /* a comment */ (
                $a === 20
                && $a === 21
            ):
                break;
            case
                22:
                break;
            case ( // a comment
                $a === 23
            ):
                break;
            case (
                $a === 24
            )
            :
                break;
            case 25
:
                break;
            default: $a++;
                break;
        }
        switch ($a) {
            default: // a comment
                break;
        }
        switch ($a) {
            default /* a comment */ :
                break;
        }
        switch ($a):
            case 1: $a++;
                break;
        endswitch;
        switch ($a) { case 1:}
        switch ($a) {
            default
            :
                break;
        }
    }

    private function stop(): never
    {
        throw new \LogicException();
    }

    private function go(): void {}

    public function otherStatements(int $a): void
    {
        switch ($a) {
            case 1:
                echo $a;
        }
        switch ($a) {
            case 2:
                while ($a > 0) {
                    $a--;
                }
        }
    }

    public function commentedConditions(int $a, int $b): void
    {
        switch (true) {
            case (
                // the first of the two
                $a === 1
                && $b === 2
            ):
                break;
            case (
                /* the first of the two */
                # and a word more
                $a === 3
                // the second of the two
                && $b === 4
            ):
                break;
        }
    }
}
