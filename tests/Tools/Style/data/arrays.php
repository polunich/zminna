<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style\Data;

final class Arrays
{
    /**
     * @return array<mixed>
     */
    public function cases(int $a): array
    {
        $b = [
            'multi',
            ['values' => 1, 5, 7],
            [
                'nested',
            ],
        ];
        $c =
            [
                'alone',
            ];
        $d = $a > 0
            ? [
                'operator',
            ]
            : [];
        $e = [
            'key' =>
                [
                    'value',
                ],
        ];
        $f = array_merge(
            [
                'argument',
            ],
            $b,
        );
        $g = array(
            'long',
        );
        $h = [ // a comment
            'comment',
        ];
        $i = [
            /* a comment */
            [
                'after a comment',
            ],
        ];
        $j = $a === 1
            ?? /* a comment */
            [
                'after an operator',
            ];
        [$k, $l] = [
            1,
            2,
        ];

        return [$b, $c, $d, $e, $f, $g, $h, $i, $j, $k, $l, $this->more()];
    }

    /**
     * @return list<string>
     */
    private function more(): array
    {
        return
            [
                'returned',
            ];
    }

    /**
     * @return array<mixed>
     */
    public function others(): array
    {
        $a =
            array(
                'long alone',
            );
        $b =
            ['on one line'];

        return [$a, $b];
    }
}
