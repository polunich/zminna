<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

/**
 * a text with what takes the place of its placeholders
 *
 * @internal
 */
final readonly class ReplacedText
{
    /**
     * @param list<string> $characterReferences those of `CharacterReferences`
     *        that the replacement wrote into the text, each once
     */
    public function __construct(
        public string $text,
        public array $characterReferences = [],
    ) {}
}
