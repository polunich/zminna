<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Infrastructure\TextSink;

use Polunich\Zminna\Replacement\Application\Interactivity\InteractivityTexts;
use Polunich\Zminna\Replacement\Application\Interactivity\StorePart;
use Polunich\Zminna\Replacement\Application\Report\Failure;
use Polunich\Zminna\Replacement\Application\Report\FailureReports;
use Polunich\Zminna\Replacement\Application\TextSink\TextAttributes;
use Polunich\Zminna\Replacement\Application\TextSink\TextSinkFinder;
use Polunich\Zminna\Replacement\Domain\JsonPath\QueryArgument\QueryArgument;
use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Replacement\Domain\TextSinkKind;
use Polunich\Zminna\Shared\Domain\Pcre;
use Polunich\Zminna\Shared\Domain\PcreException;

/**
 * finds the text sinks of the spans of an HTML text
 * by the tokens that the tag processor of WordPress finds in the text
 * with a mark at both ends of each span.
 * a span that goes on past the end of a text sink,
 * as a tag whose value holds the quote that ends an attribute,
 * stands in none: what would take its place would take that end as well
 * and leave what follows it to another part of the HTML
 *
 * @internal
 */
final class WordPressTextSinkFinder implements TextSinkFinder
{
    /**
     * the elements whose token holds their text and their closing tag
     */
    private const ATOMIC_ELEMENTS = [
        'IFRAME',
        'NOEMBED',
        'NOFRAMES',
        'SCRIPT',
        'STYLE',
        'TEXTAREA',
        'TITLE',
        'XMP',
    ];

    /**
     * the types of the tokens that a browser reads as comments in HTML,
     * as the tag processor names them:
     * WordPress 6.5 names a processing instruction `#comment`,
     * and a later version names it apart
     */
    private const COMMENT_TYPES = [
        '#comment',
        '#funky-comment',
        '#processing-instruction',
    ];

    /**
     * the start of the delimiter of a block that holds its attributes,
     * as the block parser of WordPress reads it
     */
    private const BLOCK_DELIMITER = '/\G<!--\s+wp:/';

    /**
     * the attributes of an element that name a store
     * of the Interactivity API and hold its context, an object of JSON
     */
    private const STORE_ATTRIBUTE = 'data-wp-interactive';

    private const CONTEXT_ATTRIBUTE = 'data-wp-context';

    /**
     * how many random bytes each mark of a request starts with: 128 bits,
     * the least for a value that nobody may guess,
     * so that no writer of a text makes a mark of the request
     */
    private const RANDOM_BYTE_COUNT = 16;

    /**
     * how many hexadecimal digits write the index of its span in each mark:
     * eight number more spans than a text in the memory of PHP holds
     */
    private const INDEX_DIGIT_COUNT = 8;

    /**
     * the start of each mark, without the digits of the index of its span:
     * a digit first, as a `<` before a digit begins no tag;
     * then random digits, so that no text holds a mark of its own;
     * and a space, which ends a value without quotes,
     * so that no such value holds a whole mark
     */
    private readonly string $markStart;

    /**
     * @var \Closure(string): HtmlTagProcessor
     */
    private readonly \Closure $processorOf;

    /**
     * @param (\Closure(string): HtmlTagProcessor)|null $processorOf
     *        the tag processor of a text, or null for `HtmlTagProcessor` itself
     */
    public function __construct(
        private readonly TextAttributes $textAttributes,
        private readonly FailureReports $failureReports,
        private readonly InteractivityTexts $interactivityTexts,
        ?\Closure $processorOf = null,
    ) {
        $this->processorOf = $processorOf
            ?? static fn(string $text): HtmlTagProcessor
                => new HtmlTagProcessor($text);
        $this->markStart = '0'
            . bin2hex(random_bytes(self::RANDOM_BYTE_COUNT))
            . ' ';
    }

    /**
     * gives null when the tag processor does not tell where its tokens stand
     * or the engine of regular expressions gives up a search,
     * each of which is reported once in a request
     *
     * @param list<int> $starts the offset of each span, in order
     * @param list<int> $ends the offset after each span
     *
     * @return array<int, TextSink>|null
     */
    public function sinks(string $text, array $starts, array $ends): ?array
    {
        if ($starts === []) {
            return [];
        }

        try {
            return $this->tokenSinks($text, $starts, $ends);
        } catch (PcreException $exception) {
            $this->failureReports->reportOnce(
                __METHOD__,
                Failure::RegularExpressionFailed,
                $exception->getMessage(),
            );

            return null;
        }
    }

    /**
     * the text sinks by the tokens of the text with its marks,
     * or null when the tag processor does not tell where they stand
     *
     * @param non-empty-list<int> $starts
     * @param list<int> $ends
     *
     * @return array<int, TextSink>|null
     *
     * @throws PcreException
     */
    private function tokenSinks(
        string $text,
        array $starts,
        array $ends,
    ): ?array {
        [$markedText, $spans] = $this->marked($text, $starts, $ends);
        $processor = ($this->processorOf)($markedText);
        $elements = new OpenElements();
        $sinks = [];
        $spanCount = count($starts);
        $nextSpan = 0;
        $token = 0;

        // a mark holds no `<` and no `>`, which end every token,
        // so that each mark ends in the token it starts in.
        // between two tokens stands at most the `>` of a tag,
        // which the bounds of the token of a tag leave out in WordPress 6.5,
        // so that a span starts in the first token that ends after its start
        while ($nextSpan < $spanCount && $processor->next_token()) {
            $bounds = $processor->tokenBounds();

            if ($bounds === null) {
                $this->failureReports->reportOnce(
                    __METHOD__,
                    Failure::TagProcessorGaveNoBounds,
                );

                return null;
            }

            $spansInToken = [];

            while (
                $nextSpan < $spanCount
                && $spans[$nextSpan][0] < $bounds[1]
            ) {
                if ($spans[$nextSpan][1] <= $bounds[1]) {
                    $spansInToken[$nextSpan] = $spans[$nextSpan];
                }

                $nextSpan++;
            }

            $sinks += $this->readToken(
                $processor,
                $markedText,
                $bounds[0],
                $spansInToken,
                $token,
                $elements,
            );
            $token++;
        }

        return $sinks;
    }

    /**
     * the text with the mark of each span at both of its ends,
     * and the offsets of the start of the first and of the end of the other.
     * the marks have one length, so that none begins another
     *
     * @param list<int> $starts
     * @param list<int> $ends
     *
     * @return array{string, list<array{int, int}>}
     */
    private function marked(string $text, array $starts, array $ends): array
    {
        $markedText = '';
        $spans = [];
        $copied = 0;

        foreach ($starts as $i => $start) {
            $mark = $this->markStart
                . sprintf('%0' . self::INDEX_DIGIT_COUNT . 'x', $i);
            $markedText .= substr($text, $copied, $start - $copied);
            $markedStart = strlen($markedText);
            $markedText .= $mark
                . substr($text, $start, $ends[$i] - $start)
                . $mark;
            $spans[] = [$markedStart, strlen($markedText)];
            $copied = $ends[$i];
        }

        return [$markedText . substr($text, $copied), $spans];
    }

    /**
     * reads the current token of the processor:
     * gives the text sink of each of its spans,
     * and opens or closes its element, or ends a run, in the open elements.
     * a browser drops a doctype and a closing tag without a name here,
     * so that they end no run
     *
     * @param int $start the offset where the token starts
     * @param array<int, array{int, int}> $spansInToken the offsets
     *        of the spans that the token holds, by their indexes
     *
     * @return array<int, TextSink>
     */
    private function readToken(
        HtmlTagProcessor $processor,
        string $markedText,
        int $start,
        array $spansInToken,
        int $token,
        OpenElements $elements,
    ): array {
        $type = $processor->get_token_type();

        if ($type === '#text') {
            return array_fill_keys(
                array_keys($spansInToken),
                $elements->textSink(),
            );
        }

        if (in_array($type, self::COMMENT_TYPES, true)) {
            $elements->endRun();
            $sink = self::commentSink($markedText, $start, $token);

            return array_fill_keys(
                $sink->kind === TextSinkKind::BlockDelimiter
                    ? self::spansInStrings($markedText, $spansInToken)
                    : array_keys($spansInToken),
                $sink,
            );
        }

        if ($type !== '#tag') {
            return [];
        }

        $tagName = (string) $processor->get_token_name();

        if ($processor->is_tag_closer()) {
            $elements->close($tagName);

            return [];
        }

        $store = self::storeOf($processor) ?? $elements->store();
        $sinks = $spansInToken === []
            ? []
            : $this->attributeSinks($processor, $token, $store);

        if (self::opensElement($processor, $tagName)) {
            $elements->open($tagName, $store);
        }

        return $sinks;
    }

    private static function commentSink(
        string $markedText,
        int $start,
        int $token,
    ): TextSink {
        return match (true) {
            Pcre::firstMatch(self::BLOCK_DELIMITER, $markedText, $start)
                !== null => TextSink::inBlockDelimiter($token),
            substr($markedText, $start, strlen('<!--')) === '<!--'
                => TextSink::inComment($token),
            default => TextSink::inBogusComment($token),
        };
    }

    /**
     * the spans that end in the string of JSON that they start in,
     * which are those without a quote: no tag holds a quote after a backslash,
     * so that every quote in a span ends the string
     *
     * @param array<int, array{int, int}> $spans
     *
     * @return list<int>
     */
    private static function spansInStrings(
        string $markedText,
        array $spans,
    ): array {
        return array_keys(array_filter(
            $spans,
            static fn(array $span): bool => !str_contains(
                substr($markedText, $span[0], $span[1] - $span[0]),
                '"',
            ),
        ));
    }

    /**
     * whether the tag of the name opens an element
     * that holds the tokens after it: one that is no void element,
     * whose token does not hold its text, and that does not close itself
     */
    private static function opensElement(
        HtmlTagProcessor $processor,
        string $tagName,
    ): bool {
        return !\WP_HTML_Processor::is_void($tagName)
            && !in_array($tagName, self::ATOMIC_ELEMENTS, true)
            && !$processor->has_self_closing_flag();
    }

    /**
     * the text sinks of the spans in the quoted values of the current tag:
     * the value of an attribute that holds text for a reader is one,
     * and so is each text that a script shows from a context.
     * a span anywhere else in the token, as in another attribute
     * or in the text of a script, stands in none
     *
     * @return array<int, TextSink>
     */
    private function attributeSinks(
        HtmlTagProcessor $processor,
        int $token,
        ?string $store,
    ): array {
        $sinks = [];
        $textAttributes = $this->textAttributes->names();
        $names = $processor->get_attribute_names_with_prefix('') ?? [];

        foreach ($names as $name) {
            $value = is_string($name) && in_array($name, $textAttributes, true)
                ? $processor->get_attribute($name)
                : null;

            if (is_string($value)) {
                $sinks += array_fill_keys(
                    $this->markedSpans($value),
                    TextSink::inAttribute($token, (string) $name),
                );
            }
        }

        $contexts = $this->textsOfContexts($processor, $store);

        foreach ($contexts as [$name, $path, $text]) {
            $sinks += array_fill_keys(
                $this->markedSpans($text),
                TextSink::inInteractivityContext($token, $name, $path),
            );
        }

        return $sinks;
    }

    /**
     * the spans that the text holds whole, from the first mark to the other
     *
     * @return list<int>
     */
    private function markedSpans(string $text): array
    {
        $matches = Pcre::allMatches(
            "/{$this->markStart}([0-9a-f]{" . self::INDEX_DIGIT_COUNT . '})/',
            $text,
        );
        $markCounts = array_count_values($matches[1] ?? []);

        return array_map(
            static fn(int|string $index): int => intval((string) $index, 16),
            array_keys($markCounts, 2, true),
        );
    }

    /**
     * the texts that a script shows from the contexts
     * that the current tag gives to stores,
     * each after the name of its attribute and its normalized path
     *
     * @return list<array{string, string, string}>
     */
    private function textsOfContexts(
        HtmlTagProcessor $processor,
        ?string $store,
    ): array {
        $texts = [];
        $names = $processor
            ->get_attribute_names_with_prefix(self::CONTEXT_ATTRIBUTE) ?? [];

        foreach ($names as $name) {
            $value = is_string($name)
                ? $processor->get_attribute($name)
                : null;

            // a name with a suffix is no context, one with an ID is
            if (
                !is_string($value)
                || preg_match('/^data-wp-context(?:---.+)?$/D', $name) !== 1
            ) {
                continue;
            }

            [$contextStore, $queryArgument] = self::context($value, $store);
            $queries = $this->interactivityTexts->queries()[$contextStore]
                ?? [];

            foreach ($queryArgument->leaves(...$queries) as $leaf) {
                if (is_string($leaf->value)) {
                    $texts[] = [
                        $name,
                        $leaf->location->normalizedPath(),
                        $leaf->value,
                    ];
                }
            }
        }

        return $texts;
    }

    /**
     * the store of a context, '' where it has none, and what the context holds:
     * it names its store itself, as `store::{...}`,
     * or belongs to the store of the element
     *
     * @return array{string, QueryArgument}
     */
    private static function context(string $value, ?string $store): array
    {
        $json = $value;

        if (preg_match('/^([\w\-_\/]+)::(.+)$/Ds', $value, $parts) === 1) {
            [, $store, $json] = $parts;
        }

        return [
            $store ?? '',
            new QueryArgument([
                StorePart::Context->value => json_decode($json, true),
            ]),
        ];
    }

    /**
     * the store that the current tag names, or null where it names none
     */
    private static function storeOf(HtmlTagProcessor $processor): ?string
    {
        $value = $processor->get_attribute(self::STORE_ATTRIBUTE);

        if (!is_string($value)) {
            return null;
        }

        $decoded = json_decode($value, true);
        $store = is_array($decoded) ? $decoded['namespace'] ?? null : $value;

        return is_string($store) && $store !== '' ? $store : null;
    }
}
