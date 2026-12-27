<?php

declare(strict_types=1);

namespace Polunich\Zminna\Shared\Domain;

/**
 * searches of a text by a regular expression in which no match
 * and a search that the engine gave up differ:
 * the functions of PHP answer the latter with false,
 * which code that looks for a match reads as none
 *
 * @internal
 */
final class Pcre
{
    /**
     * the first match from the offset on, or null where the text holds none
     *
     * @return array<int|string, string>|null as `preg_match()` gives it
     *
     * @throws PcreException where the engine gives up
     */
    public static function firstMatch(
        string $pattern,
        string $text,
        int $offset = 0,
    ): ?array {
        $match = [];
        $found = preg_match($pattern, $text, $match, 0, $offset);

        return self::checked($found) === 1 ? $match : null;
    }

    /**
     * the first match from the offset on, each part with its offset,
     * or null where the text holds none
     *
     * @return array<int|string, array{string, int}>|null
     *         as `preg_match()` gives it with `PREG_OFFSET_CAPTURE`
     *
     * @throws PcreException where the engine gives up
     */
    public static function firstMatchWithOffsets(
        string $pattern,
        string $text,
        int $offset = 0,
    ): ?array {
        $match = [];
        $found = preg_match(
            $pattern,
            $text,
            $match,
            PREG_OFFSET_CAPTURE,
            $offset,
        );

        return self::checked($found) === 1 ? $match : null;
    }

    /**
     * every match of the text, part by part
     *
     * @return array<int|string, list<string>> as `preg_match_all()` gives it
     *
     * @throws PcreException where the engine gives up
     */
    public static function allMatches(string $pattern, string $text): array
    {
        $matches = [];
        self::checked(preg_match_all($pattern, $text, $matches));

        return $matches;
    }

    /**
     * @template T
     *
     * @param T|false $found
     *
     * @return T
     *
     * @throws PcreException
     */
    private static function checked(mixed $found): mixed
    {
        if ($found === false) {
            // the message is one of the fixed texts of PHP, without markup
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new PcreException(preg_last_error_msg());
        }

        return $found;
    }
}
