<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Replacement\Domain\TextSinkKind;
use Polunich\Zminna\Tag\Domain\Scanner\TagKind;

/**
 * the fallbacks of a text, whose tags or their placeholders stand in it:
 * each closing tag matches the nearest opening tag before it
 * that is not yet closed in the same text sink
 *
 * @internal
 */
final class Fallbacks
{
    /**
     * the index of the opening and of the closing tag of each pair,
     * in the order of the opening tags
     *
     * @param list<int> $ends the offset after each tag
     * @param array<int, TagKind> $kinds what each tag is that may pair,
     *        by its index
     * @param array<int, TextSink> $sinks the text sinks of the tags, by index;
     *        those that stand in none pair as well
     *
     * @return list<array{int, int}>
     */
    public static function pairs(
        string $text,
        array $ends,
        array $kinds,
        array $sinks,
    ): array {
        // the opening tags that a closing tag may match
        // and the end of the last tag, by the text sink.
        // only the text since the last tag is read for each tag,
        // so that nested fallbacks are not read again at every level.
        // the tag itself is read as well,
        // since its characters stand in the fallbacks around it;
        // a closing tag holds none that ends a fallback
        $openTagIndices = [];
        $lastEnds = [];
        $pairs = [];

        foreach ($kinds as $i => $kind) {
            if ($kind === TagKind::SelfClosingTag) {
                continue;
            }

            $sink = $sinks[$i] ?? null;
            $key = $sink === null ? '' : $sink->key;
            $openTagIndices[$key] ??= [];

            if (
                $openTagIndices[$key] !== []
                && self::holdsBound($text, $lastEnds[$key], $ends[$i], $sink)
            ) {
                $openTagIndices[$key] = [];
            }

            $lastEnds[$key] = $ends[$i];

            if ($kind === TagKind::OpeningTag) {
                $openTagIndices[$key][] = $i;

                continue;
            }

            $openTagIndex = array_pop($openTagIndices[$key]);

            if ($openTagIndex !== null) {
                $pairs[] = [$openTagIndex, $i];
            }
        }

        usort($pairs, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        return $pairs;
    }

    /**
     * whether the text from the first offset to the second one
     * holds a character that ends every fallback of the text sink
     */
    private static function holdsBound(
        string $text,
        int $start,
        int $end,
        ?TextSink $sink,
    ): bool {
        $bounds = self::bounds($sink);

        // where the list of characters is empty,
        // `strcspn()` of PHP 8.3 stops at a NUL byte
        return $bounds !== ''
            && strcspn($text, $bounds, $start, $end - $start) < $end - $start;
    }

    /**
     * the characters that no fallback holds in the text sink,
     * as they end the part of a text that both its tags stand in:
     * a string of the JSON in the delimiter of a block,
     * and outside every text sink a tag, a value of an attribute or a string
     */
    private static function bounds(?TextSink $sink): string
    {
        return match ($sink?->kind) {
            null => '<>"',
            TextSinkKind::BlockDelimiter => '"',
            default => '',
        };
    }
}
