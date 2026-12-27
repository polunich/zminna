<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain;

/**
 * the arguments of a tag as the scanner reads them
 *
 * @internal
 */
final readonly class Arguments
{
    /**
     * @param int $end the offset after the arguments
     *        and the whitespace that follows them
     * @param array<string, string> $values the value of each argument,
     *        by its name as written
     */
    public function __construct(
        public int $end,
        public array $values,
    ) {}

    /**
     * the arguments that the source of the tag gets, by name, sorted by name
     *
     * @return array<string, string>
     */
    public function ofSource(): array
    {
        $grammar = new Grammar();
        $arguments = [];

        foreach ($this->values as $name => $value) {
            if (!$grammar->reservesName($name)) {
                $arguments[$name] = $value;
            }
        }

        ksort($arguments, SORT_STRING);

        return $arguments;
    }

    /**
     * the arguments that the formatter of the tag gets,
     * by their names without the prefix, sorted by name
     *
     * @return array<string, string>
     */
    public function ofFormatter(): array
    {
        $arguments = [];

        foreach ($this->values as $prefixedName => $value) {
            if (str_starts_with($prefixedName, Grammar::FORMAT_PREFIX)) {
                $name = substr($prefixedName, strlen(Grammar::FORMAT_PREFIX));
                $arguments[$name] = $value;
            }
        }

        ksort($arguments, SORT_STRING);

        return $arguments;
    }
}
