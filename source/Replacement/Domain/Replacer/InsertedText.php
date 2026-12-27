<?php

declare(strict_types=1);

namespace Polunich\Zminna\Replacement\Domain\Replacer;

use Polunich\Zminna\Replacement\Domain\TextSink;
use Polunich\Zminna\Replacement\Domain\TextSinkKind;
use Polunich\Zminna\Shared\Domain\Pcre;
use Polunich\Zminna\Shared\Domain\PcreException;
use Polunich\Zminna\Tag\Domain\Scanner\Scanner;

/**
 * an HTML text built part by part,
 * with insertions in place of its placeholders.
 * neither an insertion nor what it joins with the text around it
 * is anything that WordPress or a browser reads as more than text;
 * what is more than text already around a placeholder stays
 *
 * @internal
 */
final class InsertedText
{
    /**
     * what is more than text, besides the tags `((zminna`:
     * the first group of each pattern is the character
     * without which it is none.
     * an escape of `<` comes with the backslashes before it,
     * which `matches()` counts:
     * a group repeated for each two of them
     * would take the engine a step each, up to its limit
     */
    private const PATTERNS = [
        // a shortcode, up to the end of its name, in the characters
        // that `add_shortcode()` accepts, but for quotes,
        // as one follows a bracket of the syntax of JSON
        '~(\[)/?+[^<>&/\[\]=\'"\x00-\x20]*+~',
        // an address alone on its line or in its paragraph,
        // in place of which `WP_Embed::autoembed()` puts what it shows.
        // the tag of a paragraph is read once, however many begin in it
        '~(?|^[^\S\n]*+\Khttps?:/(/)[^\s<>"]++(?=[^\S\n]*+$)'
            . '|<p(?: [^>]*+(*SKIP)>|>)\s*+\Khttps?:/(/)[^\s<>"]++(?=\s*+</p>)'
            . ')~im',
        // the delimiter of a block, up to the end of the name of the block
        '~<!--\s++/?+wp(:)[a-z0-9_/-]*+~',
        // a tag, up to the end of its name,
        // or what a browser reads as a comment up to the first `>`,
        // also in the JSON of the delimiter of a block,
        // where a backslash before another one escapes it
        '~(?|(<)|(?<!\\\\)(\\\\++u003c))'
            . '(?:[!?]|(?:\\\\?+/)?+[a-z][^\s/><]*+|\\\\?+/)~i',
        // the start of a comment and the end of one, there as well
        '~(?:<|\\\\u003c)!(?:-|\\\\u002d)(-|\\\\u002d)~i',
        '~(?:-|\\\\u002d){2}!?+(>|\\\\u003e)~i',
    ];

    /**
     * what the JSON in the delimiter of a block holds for `&`
     */
    private const JSON_AMPERSAND = '\u0026';

    /**
     * the text with the insertions
     */
    private string $text = '';

    /**
     * the text with the placeholders in their places
     */
    private string $setAside = '';

    /**
     * the offset of each insertion in the text
     *
     * @var list<int>
     */
    private array $starts = [];

    /**
     * the offset after each insertion in the text
     *
     * @var list<int>
     */
    private array $ends = [];

    /**
     * the offset after what each insertion takes the place of,
     * in the text with the placeholders
     *
     * @var list<int>
     */
    private array $endsSetAside = [];

    /**
     * the text sink of each insertion
     *
     * @var list<TextSink>
     */
    private array $sinks = [];

    /**
     * the references that the insertions hold
     * and that stand in place of a character, as keys
     *
     * @var array<string, true>
     */
    private array $references = [];

    /**
     * adds a part that the text holds with its placeholders as well
     */
    public function add(string $part): void
    {
        $this->text .= $part;
        $this->setAside .= $part;
    }

    /**
     * adds an insertion in a text sink
     *
     * @param string $setAside what it takes the place of
     */
    public function insert(
        string $insertion,
        TextSink $sink,
        string $setAside,
    ): void {
        $this->starts[] = strlen($this->text);
        $this->text .= $insertion;
        $this->ends[] = strlen($this->text);
        $this->setAside .= $setAside;
        $this->endsSetAside[] = strlen($this->setAside);
        $this->sinks[] = $sink;
        $this->references += array_fill_keys(
            CharacterReferences::writtenIn(
                $sink->kind === TextSinkKind::BlockDelimiter
                    ? str_replace(self::JSON_AMPERSAND, '&', $insertion)
                    : $insertion,
            ),
            true,
        );
    }

    /**
     * the text with a reference,
     * or an escape of JSON in a context of the Interactivity API,
     * in place of one character of everything that is more than text
     * and was not with the placeholders
     *
     * @throws PcreException where the engine of regular expressions gives up
     *         a search, so that nothing tells what an insertion makes
     */
    public function escapedText(): ReplacedText
    {
        $edits = $this->sinks === [] ? [] : $this->edits();
        $escaped = '';
        $copied = 0;
        $references = $this->references;

        foreach ($edits as $offset => [$length, $written, $reference]) {
            $escaped .= substr($this->text, $copied, $offset - $copied)
                . $written;
            $copied = $offset + $length;

            if ($reference !== null) {
                $references[$reference] = true;
            }
        }

        return new ReplacedText(
            $escaped . substr($this->text, $copied),
            array_keys($references),
        );
    }

    /**
     * @return array<int, array{int, string, string|null}> in order,
     *         by the offset of a character, its length,
     *         what takes its place, and the reference that this holds, if any
     */
    private function edits(): array
    {
        $edits = $this->editsOf(
            self::tags($this->text),
            self::tags($this->setAside),
        );

        foreach (self::PATTERNS as $pattern) {
            $edits += $this->editsOf(
                self::matches($pattern, $this->text),
                self::matches($pattern, $this->setAside),
            );
        }

        ksort($edits);

        return $edits;
    }

    /**
     * the edits of what is found in the text
     * and not found alike at the same place among the placeholders
     *
     * @param \Generator<int, array{string, int, string}> $found
     *        in order, by the offset of each: its text,
     *        and the offset of the character without which it is none,
     *        with the character
     * @param \Generator<int, array{string, int, string}> $foundSetAside
     *        what is found so among the placeholders
     *
     * @return array<int, array{int, string, string|null}>
     *         as `edits()` gives them
     */
    private function editsOf(
        \Generator $found,
        \Generator $foundSetAside,
    ): array {
        $edits = [];
        $next = 0;

        foreach ($found as $offset => [$text, $start, $character]) {
            while (($this->ends[$next] ?? INF) <= $offset) {
                $next++;
            }

            $offsetSetAside = $this->offsetSetAside($offset, $next);

            while (
                $foundSetAside->valid()
                && $foundSetAside->key() < $offsetSetAside
            ) {
                $foundSetAside->next();
            }

            if (
                $foundSetAside->key() !== $offsetSetAside
                || ($foundSetAside->current()[0] ?? null) !== $text
            ) {
                $written = self::written(
                    $character,
                    $this->sinkOf($next, $offset + strlen($text)),
                );

                if ($written !== null) {
                    $edits[$start] = [strlen($character), ...$written];
                }
            }
        }

        return $edits;
    }

    /**
     * the offset among the placeholders of what stands at the offset,
     * or -1 for one in an insertion
     *
     * @param int $next the index of the first insertion
     *        that ends after the offset
     */
    private function offsetSetAside(int $offset, int $next): int
    {
        if (($this->starts[$next] ?? INF) <= $offset) {
            return -1;
        }

        return $offset
            - ($this->ends[$next - 1] ?? 0)
            + ($this->endsSetAside[$next - 1] ?? 0);
    }

    /**
     * the text sink of the insertion that made what ends at the offset:
     * the last one that starts up to there, if any
     *
     * @param int $next the index of the first insertion
     *        that ends after the start of what is found
     */
    private function sinkOf(int $next, int $end): ?TextSink
    {
        $i = $next;

        while (($this->starts[$i] ?? INF) <= $end) {
            $i++;
        }

        return $this->sinks[$i - 1] ?? null;
    }

    /**
     * what a reader of the text sink takes for the character as text,
     * or null where it is text there already: an escape of JSON
     * outside the delimiter of a block, and a `>` outside a comment.
     * a block prints a string of its attributes as HTML,
     * and a script shows a string as it is
     *
     * @param string $character as the text holds it: it may be an escape
     *
     * @return array{string, string|null}|null with the reference
     *         that it holds, if any
     */
    private static function written(string $character, ?TextSink $sink): ?array
    {
        $kind = $sink?->kind;

        if ($kind === TextSinkKind::BlockDelimiter) {
            return self::writtenInBlockDelimiter($character);
        }

        $isTextAlready = self::isEscape($character)
            || ($character === '>' && $kind !== TextSinkKind::Comment);

        if ($isTextAlready) {
            return null;
        }

        if ($kind === TextSinkKind::InteractivityContext) {
            return [sprintf('\u%04x', ord($character)), null];
        }

        $reference = CharacterReferences::of($character);

        return [$reference, $reference];
    }

    /**
     * what the block prints for the character of its delimiter as text:
     * the reference to it, in the form that the JSON of the attributes takes
     *
     * @param string $character as the text holds it: it may be an escape
     *
     * @return array{string, string} with the reference that it holds
     */
    private static function writtenInBlockDelimiter(string $character): array
    {
        $read = self::isEscape($character)
            ? chr((int) hexdec(substr($character, strlen('\u'))))
            : $character;
        $reference = CharacterReferences::of($read);

        // the colon stands in the name of the block, before the JSON
        if ($read === ':') {
            return [$reference, $reference];
        }

        return [
            str_replace('&', self::JSON_AMPERSAND, $reference),
            $reference,
        ];
    }

    /**
     * whether the character is written as an escape of JSON, such as `\u0026`
     */
    private static function isEscape(string $character): bool
    {
        return strlen($character) > 1;
    }

    /**
     * @return \Generator<int, array{string, int, string}>
     *         as `editsOf()` takes them
     *
     * @throws PcreException
     */
    private static function matches(string $pattern, string $text): \Generator
    {
        $searched = 0;

        while (
            ($found = Pcre::firstMatchWithOffsets($pattern, $text, $searched))
                !== null
        ) {
            [[$match, $offset], [$character, $characterOffset]] = $found;
            $searched = $offset + strlen($match);
            // each two backslashes before an escape are one of the text;
            // one that is left over escapes the backslash of the escape,
            // which then is no escape
            $backslashCount = strspn($character, '\\') - 1;

            if ($backslashCount % 2 === 1) {
                $searched = $characterOffset + $backslashCount + 1;

                continue;
            }

            if ($backslashCount > 0) {
                $match = substr($match, $backslashCount);
                $offset += $backslashCount;
                $character = substr($character, $backslashCount);
                $characterOffset += $backslashCount;
            }

            yield $offset => [$match, $characterOffset, $character];
        }
    }

    /**
     * the tags `((zminna`, none without its second parenthesis
     *
     * @return \Generator<int, array{string, int, string}>
     *         as `editsOf()` takes them
     */
    private static function tags(string $text): \Generator
    {
        if (!Scanner::mayFindTags($text)) {
            return;
        }

        $tokens = (new Scanner())->tokens($text);

        foreach ($tokens->starts as $i => $start) {
            yield $start => [
                substr($text, $start, $tokens->length($i)),
                $start + 1,
                '(',
            ];
        }
    }
}
