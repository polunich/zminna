<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain;

/**
 * a self-closing or an opening tag that the scanner found in a text,
 * with the source it names and its arguments.
 * only the scanner builds one
 *
 * @api
 */
final readonly class Tag
{
    /**
     * @internal
     *
     * @param array<string, string> $arguments
     * @param array<string, string> $formatArguments
     */
    public function __construct(
        private string $text,
        private string $source,
        private array $arguments,
        private bool $opensFallback,
        private ?string $format = null,
        private array $formatArguments = [],
    ) {}

    /**
     * the tag as written, its whitespace included
     */
    public function text(): string
    {
        return $this->text;
    }

    /**
     * the name of the source, the value of the argument `source`
     */
    public function source(): string
    {
        return $this->source;
    }

    /**
     * the arguments that the source gets, by name, sorted by name:
     * neither `source`, nor `format`, nor the arguments of the formatter
     *
     * @return array<string, string>
     */
    public function arguments(): array
    {
        return $this->arguments;
    }

    /**
     * whether it is an opening tag, ending in `))`, which opens a fallback,
     * or a self-closing tag, ending in `/))`
     */
    public function opensFallback(): bool
    {
        return $this->opensFallback;
    }

    /**
     * the name of the formatter, the value of the argument `format`,
     * or null when the tag names none
     */
    public function format(): ?string
    {
        return $this->format;
    }

    /**
     * the arguments that the formatter gets, those that start with `format_`,
     * by their names without the prefix, sorted by name
     *
     * @return array<string, string>
     */
    public function formatArguments(): array
    {
        return $this->formatArguments;
    }
}
