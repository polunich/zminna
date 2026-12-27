<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument;

/**
 * where a node stands in a structure:
 * the keys that lead to it from the root,
 * an integer for an element of an array
 * and a string for a member of an object
 *
 * @internal
 */
final readonly class Location
{
    /**
     * the escapes of the characters of a name
     * that a normalized path writes as a backslash and one character
     * (RFC 9535, 2.7); it writes the other control characters
     * as `\u00` and two lowercase hexadecimal digits
     */
    private const ESCAPES = [
        "\x08" => '\b',
        "\x09" => '\t',
        "\x0A" => '\n',
        "\x0C" => '\f',
        "\x0D" => '\r',
        "'" => "\\'",
        '\\' => '\\\\',
    ];

    /**
     * @param list<int|string> $keys
     */
    public function __construct(public array $keys = []) {}

    /**
     * the location of the element of the array that stands here
     */
    public function element(int $index): self
    {
        return new self([...$this->keys, $index]);
    }

    /**
     * the location of the member of the object that stands here
     */
    public function member(string $name): self
    {
        return new self([...$this->keys, $name]);
    }

    /**
     * the normalized path of the location (RFC 9535, 2.7), as `$['a'][0]`
     */
    public function normalizedPath(): string
    {
        $paths = $this->normalizedPathsFromRoot();

        return $paths[array_key_last($paths)];
    }

    /**
     * the normalized paths of the nodes that lead to the location:
     * of the root, of each node on the way and of the location itself
     *
     * @return non-empty-list<string>
     */
    public function normalizedPathsFromRoot(): array
    {
        $path = '$';
        $paths = [$path];

        foreach ($this->keys as $key) {
            $path .= is_int($key)
                ? "[{$key}]"
                : "['" . self::escaped($key) . "']";
            $paths[] = $path;
        }

        return $paths;
    }

    private static function escaped(string $name): string
    {
        return (string) preg_replace_callback(
            '/[\x00-\x1F\'\\\\]/',
            static fn(array $match): string => self::ESCAPES[$match[0]]
                ?? sprintf('\u%04x', ord($match[0])),
            $name,
        );
    }
}
