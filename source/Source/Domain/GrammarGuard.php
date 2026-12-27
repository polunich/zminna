<?php

declare(strict_types=1);

namespace Polunich\Zminna\Source\Domain;

use Polunich\Zminna\Shared\Domain\MessageValue;
use Polunich\Zminna\Tag\Domain\Grammar;

/**
 * refuses a name or a value that no tag can give,
 * for each type that a plugin builds with one,
 * so that every refusal states the rule in the same words
 *
 * @internal
 */
final readonly class GrammarGuard
{
    private Grammar $grammar;

    public function __construct()
    {
        $this->grammar = new Grammar();
    }

    /**
     * refuses what cannot name an argument of a source or of a formatter;
     * PHP turns a string key such as `7` into an integer
     *
     * @throws \InvalidArgumentException
     */
    public function requireName(int|string $name): void
    {
        if (!$this->grammar->acceptsArgumentName((string) $name)) {
            throw new \InvalidArgumentException(sprintf(
                '%s cannot name an argument of a source or of a formatter. a name is a lowercase letter, then lowercase letters, digits and "_".',
                json_encode($name, MessageValue::FLAGS),
            ));
        }
    }

    /**
     * refuses what cannot name an argument that a source gets:
     * what names no argument, and what the grammar reserves
     *
     * @throws \InvalidArgumentException
     */
    public function requireArgumentName(int|string $name): void
    {
        $this->requireName($name);

        if ($this->grammar->reservesName((string) $name)) {
            throw new \InvalidArgumentException(sprintf(
                'a source gets no argument of the name %s. the names "source", "format" and those that start with "format_" are reserved.',
                json_encode($name, MessageValue::FLAGS),
            ));
        }
    }

    /**
     * refuses what cannot be the value of an argument of a tag
     *
     * @throws \InvalidArgumentException
     */
    public function requireValue(string $value): void
    {
        if (!$this->grammar->acceptsValue($value)) {
            throw new \InvalidArgumentException(sprintf(
                '%s cannot be the value of an argument of a tag. a value is one line of text in UTF-8, not empty, without a control character such as a tab, a space at either end, two spaces in a row, a no-break space, a zero-width space or a character reference of HTML.',
                json_encode($value, MessageValue::FLAGS),
            ));
        }
    }
}
