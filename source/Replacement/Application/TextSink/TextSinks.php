<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TextSink;

use Polunich\Zminna\Replacement\Domain\TextKind;
use Polunich\Zminna\Replacement\Domain\TextSink;

/**
 * the text sinks of a text by its kind
 *
 * @internal
 */
final readonly class TextSinks
{
    public function __construct(private TextSinkFinder $sinkFinder) {}

    /**
     * the text sink of each span of the text, by its index,
     * for the spans that stand in one:
     * in HTML where a browser reads the span as text (`TextSinkFinder`),
     * in a plain text the text as a whole, and none in a verbatim text;
     * null where nothing tells them, as in HTML that cannot be read
     *
     * @param list<int> $starts the offset of each span
     * @param list<int> $ends the offset after each span
     *
     * @return array<int, TextSink>|null
     */
    public function of(
        TextKind $textKind,
        string $text,
        array $starts,
        array $ends,
    ): ?array {
        return match ($textKind) {
            TextKind::Html => $this->sinkFinder->sinks($text, $starts, $ends),
            TextKind::PlainText => array_fill(
                0,
                count($starts),
                TextSink::inPlainText(),
            ),
            TextKind::Verbatim => [],
        };
    }
}
