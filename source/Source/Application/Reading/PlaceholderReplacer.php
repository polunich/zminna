<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Application\Reading;

/**
 * puts the values into a text that other code gives during a read,
 * which holds placeholders where such code kept it
 * from an earlier rendering
 *
 * @internal
 */
interface PlaceholderReplacer
{
    /**
     * the plain text with the value of each tag in place of its placeholder
     */
    public function replace(string $text): string;
}
