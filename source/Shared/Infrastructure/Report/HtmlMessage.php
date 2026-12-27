<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Infrastructure\Report;

/**
 * the parts of a message in HTML, as WordPress writes its own
 *
 * @internal
 */
final readonly class HtmlMessage
{
    /**
     * the name of a hook, a class or a path as an element `code`
     */
    public static function code(string $name): string
    {
        return '<code>' . $name . '</code>';
    }

    /**
     * @param array<string> $arguments
     *
     * @return list<string>
     */
    public static function escaped(array $arguments): array
    {
        return array_values(array_map(esc_html(...), $arguments));
    }
}
