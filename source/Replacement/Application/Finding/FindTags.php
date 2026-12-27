<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\Finding;

use Polunich\Zminna\Replacement\Application\Report\Notification;
use Polunich\Zminna\Replacement\Domain\Finding\Finding;
use Polunich\Zminna\Replacement\Domain\Finding\FindingKind;
use Polunich\Zminna\Replacement\Domain\Finding\PositionEncoding;
use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Shared\Application\Lifecycle;
use Polunich\Zminna\Tag\Domain\Scanner\TagKind;
use Polunich\Zminna\Tag\Domain\Scanner\Tokens;

/**
 * finds the tags of a text for an editor, with what the page does with each,
 * and the texts that start as a tag and are none.
 * no source is read
 *
 * @internal
 */
final readonly class FindTags
{
    public function __construct(
        private TagFinder $tagFinder,
        private Lifecycle $lifecycle,
    ) {}

    /**
     * the findings in the order of the text, their bounds in the encoding.
     * a text of HTML is the raw string, with its entities as written.
     * before the end of the action `init` it has no findings,
     * which goes to the notification,
     * since its text sinks depend on the attributes that show a value
     *
     * @return list<Finding>
     */
    public function __invoke(
        string $text,
        TextKind $textKind,
        PositionEncoding $positionEncoding,
        Notification $notification,
    ): array {
        if ($textKind === TextKind::Html) {
            $notification->requireInit($this->lifecycle);

            if ($notification->hasEarlyRead()) {
                return [];
            }
        }

        $textTags = $this->tagFinder->tags($text, $textKind);
        $tokens = $textTags->tokens;
        $spans = self::spans($tokens);
        $indices = array_flip(array_keys($spans));
        $positions = self::positions($text, $spans, $positionEncoding);
        $findings = [];

        foreach ($spans as $key => [$start, $end, $index, $isToken]) {
            [$startPosition, $endPosition] = $positions[$key];

            if (!$isToken) {
                $findings[] = new Finding(
                    FindingKind::Defect,
                    $startPosition,
                    $endPosition,
                    defect: $tokens->defects[$index],
                );

                continue;
            }

            $matchingTagIndex = $textTags->matchingTagIndex($index);
            $findings[] = new Finding(
                self::findingKind($tokens->kinds[$index]),
                $startPosition,
                $endPosition,
                tag: $tokens->tags[$index],
                matchingTagIndex: $matchingTagIndex === null
                    ? null
                    : $indices["t{$matchingTagIndex}"],
                keptReason: $textTags->keptReason($index),
            );
        }

        return $findings;
    }

    /**
     * the spans of the tags and of the defects in the order of the text,
     * by a key of their own,
     * `t` and the index of a tag or `d` and that of a defect:
     * the start, the end, the index, and whether it is a tag.
     * a defect never overlaps a tag, so their starts differ
     *
     * @return array<string, array{int, int, int, bool}>
     */
    private static function spans(Tokens $tokens): array
    {
        $spans = [];

        foreach ($tokens->starts as $i => $start) {
            $spans["t{$i}"] = [$start, $tokens->ends[$i], $i, true];
        }

        foreach ($tokens->defectStarts as $i => $start) {
            $spans["d{$i}"] = [$start, $tokens->defectEnds[$i], $i, false];
        }

        uasort(
            $spans,
            static fn(array $a, array $b): int => $a[0] <=> $b[0],
        );

        return $spans;
    }

    /**
     * the start and the end of each span in the encoding, by its key,
     * counted over the text once
     *
     * @param array<string, array{int, int, int, bool}> $spans
     *        in the order of their starts
     *
     * @return array<string, array{int, int}>
     */
    private static function positions(
        string $text,
        array $spans,
        PositionEncoding $positionEncoding,
    ): array {
        $offsets = [];

        foreach ($spans as [$start, $end]) {
            $offsets[$start] = 0;
            $offsets[$end] = 0;
        }

        ksort($offsets);
        $byte = 0;
        $position = 0;

        foreach (array_keys($offsets) as $offset) {
            $position += $positionEncoding->length(
                substr($text, $byte, $offset - $byte),
            );
            $offsets[$offset] = $position;
            $byte = $offset;
        }

        return array_map(
            static fn(array $span): array
                => [$offsets[$span[0]], $offsets[$span[1]]],
            $spans,
        );
    }

    private static function findingKind(TagKind $tagKind): FindingKind
    {
        return match ($tagKind) {
            TagKind::SelfClosingTag => FindingKind::SelfClosingTag,
            TagKind::OpeningTag => FindingKind::OpeningTag,
            TagKind::ClosingTag => FindingKind::ClosingTag,
        };
    }
}
