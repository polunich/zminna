<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Tools\Style\Data;

#[\Attribute]
final class Marker {}

#[\Attribute]
final class Other {}

final class Anonymous
{
    /**
     * @return list<object>
     */
    public function cases(): array
    {
        return [
            new
                #[Marker]
                class {},
            new
                #[Marker]
                #[Other]
                class {},
            new
                #[Marker, Other]
                class(1) {
                    public function __construct(public int $a) {}
                },
            new #[Marker] class {},
            new
                #[Marker] class {},
            new
            #[Marker]
            class {},
            new
                #[Marker]
                    class {},
            new
                #[Marker]

                class {},
            new
                #[Marker]

                #[Other]
                class {},
            new
                    #[Marker]
                    class {},
            new class {},
            new Marker(),
            new
                #[Marker]
                readonly class {},
            new
                #[Marker] readonly class {},
            new
                #[Marker]

                readonly class {},
        ];
    }
}
