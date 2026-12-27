<?php

declare(strict_types=1);

namespace Polunich\Zminna\Placeholder\Domain;

/**
 * what stands in a text in place of a tag until its value is put back,
 * in place of a tag and its fallback, or in place of a tag of a fallback
 *
 * @internal
 */
final readonly class Placeholder
{
    /**
     * in a case that no word has,
     * so that a string that starts with it is a placeholder, whole or cut
     */
    public const PREFIX = 'ZmInNa';

    /**
     * the digits of a placeholder: letters and digits,
     * without the letter that ends a placeholder
     * and without the one that `Wordpress` starts with,
     * which WordPress rewrites
     */
    public const DIGITS = '0123456789'
        . 'ABCDEFGHIJKLMNOPQRSTUVXY'
        . 'abcdefghijklmnopqrstuvwxyz';

    public const END = 'Z';

    public function __construct(
        public string $text,
        public Meaning $meaning,
    ) {}

    /**
     * what stands for a string that nobody can read.
     * it leaves out the text of the string, so that one object serves all:
     * a text of a visitor may hold many
     */
    public static function unreadable(): self
    {
        return new self('', Meaning::unreadable());
    }

    public function isReadable(): bool
    {
        return $this->meaning->kind !== MeaningKind::Unreadable;
    }

    /**
     * whether it tells the tag that it took the place of
     */
    public function tellsTag(): bool
    {
        return $this->meaning->tagText() !== '';
    }
}
