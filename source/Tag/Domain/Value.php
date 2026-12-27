<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain;

/**
 * the value of an argument as the scanner reads it
 *
 * @internal
 */
final readonly class Value
{
    /**
     * @param string $text the value, with its characters
     *        in place of their references and escapes
     * @param int $end the offset after the value
     *        and the whitespace that follows it
     */
    public function __construct(
        public string $text,
        public int $end,
    ) {}
}
