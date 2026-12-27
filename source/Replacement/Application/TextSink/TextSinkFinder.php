<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Application\TextSink;

use Polunich\Zminna\Replacement\Domain\TextSink;

/**
 * finds the text sink of each span of an HTML text, a tag or a placeholder,
 * whatever the span holds: another text takes its place.
 * a span stands in none in the value of an attribute
 * that is none of `TextAttributes`,
 * but for the texts that a script shows from it (`InteractivityTexts`);
 * in a value without quotes, which a space ends;
 * in the text of an element in which a browser reads no tags,
 * such as a script or a text area;
 * and where the text that it starts in ends inside the span,
 * as at a quote that ends an attribute
 *
 * @internal
 */
interface TextSinkFinder
{
    /**
     * the text sink of each span, by its index,
     * for the spans that stand in one,
     * or null when the text cannot be read, so that nothing tells them
     *
     * @param list<int> $starts the offset of each span, in order
     * @param list<int> $ends the offset after each span
     *
     * @return array<int, TextSink>|null
     */
    public function sinks(string $text, array $starts, array $ends): ?array;
}
