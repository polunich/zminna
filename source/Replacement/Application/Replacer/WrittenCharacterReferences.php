<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Replacer;

use Polunich\Zminna\Replacement\Domain\Replacer\CharacterReferences;

/**
 * the references written into HTML in the request
 * in place of characters (`CharacterReferences`).
 * code that makes a plain text of that HTML may leave them,
 * and any other reference belongs to the author of the text
 *
 * @internal
 */
final class WrittenCharacterReferences
{
    /**
     * @var array<string, true>
     */
    private array $references = [];

    /**
     * @param list<string> $references
     */
    public function add(array $references): void
    {
        $this->references += array_fill_keys($references, true);
    }

    /**
     * the plain text that code made of HTML, such as the subject of a mail,
     * with the characters in place of these references
     */
    public function decoded(string $plainText): string
    {
        return CharacterReferences::decoded(
            $plainText,
            array_keys($this->references),
        );
    }
}
