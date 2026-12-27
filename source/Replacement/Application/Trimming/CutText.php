<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Trimming;

/**
 * a text in the two parts that a trim to a number of characters makes of it
 *
 * @internal
 */
final readonly class CutText
{
    /**
     * @param string $kept what the trim keeps
     * @param string $dropped the rest of the text, which the trim drops
     */
    public function __construct(
        public string $kept,
        public string $dropped,
    ) {}
}
