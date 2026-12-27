<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Scanner;

use Polunich\Zminna\Tag\Domain\Arguments;
use Polunich\Zminna\Tag\Domain\Character;
use Polunich\Zminna\Tag\Domain\Grammar;
use Polunich\Zminna\Tag\Domain\Tag;
use Polunich\Zminna\Tag\Domain\Value;

/**
 * finds the tags of a text:
 * `((`, a space or none, `zminna`, whitespace,
 * arguments of the form `name=value` separated by whitespace,
 * where a value is any text of one line (`ValueScanner`),
 * but that of `source` and `format` a name (`Grammar::acceptsSource()`),
 * and `/))` for a self-closing tag or `))` for an opening tag,
 * which opens a fallback;
 * a closing tag is `((/zminna))`,
 * with a space allowed after `((` and before `))`.
 *
 * the scanner reads the text with `strpos()` and `strspn()`,
 * not with one pattern:
 * a pattern that repeats a group for each whitespace or argument
 * backtracks over a long text that holds no `))` until PCRE gives up.
 * each candidate ends at the first characters that no tag holds,
 * `((` among them, so two candidates share at most two bytes
 * and the scan is linear
 *
 * @internal
 */
final class Scanner
{
    /**
     * what a closing tag holds in place of the name of a tag
     */
    private const CLOSING_NAME = Grammar::CLOSING_MARK . Grammar::TAG_NAME;

    private const SELF_CLOSING_END = Grammar::CLOSING_MARK . Grammar::END;

    /**
     * the bytes that end a name outside the grammar:
     * `=`, whitespace and the first bytes of its other forms,
     * the parentheses and `/`
     */
    private const NAME_STOPS = Grammar::EQUALS_SIGN
        . Grammar::SPACE
        . "\t\r\n"
        . Character::FORM_STARTS
        . Grammar::START
        . Grammar::END
        . Grammar::CLOSING_MARK;

    private readonly Grammar $grammar;

    public function __construct()
    {
        $this->grammar = new Grammar();
    }

    /**
     * whether the text may hold a tag, as its name stands in the text
     */
    public static function mayFindTags(string $text): bool
    {
        return str_contains($text, Grammar::TAG_NAME);
    }

    /**
     * the self-closing and the opening tags of the text,
     * in the order they stand
     *
     * @return list<Tag>
     */
    public function tags(string $text): array
    {
        return array_values(array_filter(
            $this->tokens($text)->tags,
            static fn(?Tag $tag): bool => $tag !== null,
        ));
    }

    public function tokens(string $text): Tokens
    {
        $starts = [];
        $ends = [];
        $tags = [];
        $defectStarts = [];
        $defectEnds = [];
        $defects = [];
        $offset = 0;

        while (($start = strpos($text, Grammar::START, $offset)) !== false) {
            $token = $this->tokenAt($text, $start);

            if ($token === null) {
                $offset = $start + 1;

                continue;
            }

            if ($token->found instanceof Defect) {
                $defectStarts[] = $start;
                $defectEnds[] = $token->end;
                $defects[] = $token->found;
                $offset = $start + 1;

                continue;
            }

            $starts[] = $start;
            $ends[] = $token->end;
            $tags[] = $token->found;
            $offset = $token->end;
        }

        return new Tokens(
            $starts,
            $ends,
            $tags,
            $defectStarts,
            $defectEnds,
            $defects,
        );
    }

    /**
     * the tag that starts at the offset,
     * or the text that starts as one and is none; null for any other text
     */
    private function tokenAt(string $text, int $start): ?Token
    {
        $offset = self::afterLiteral(Grammar::START, $text, $start);

        if ($offset === null) {
            return null;
        }

        $offset = self::afterLiteral(Grammar::SPACE, $text, $offset) ?? $offset;
        $closingNameEnd = self::afterLiteral(
            self::CLOSING_NAME,
            $text,
            $offset,
        );

        if ($closingNameEnd !== null) {
            return self::closingToken($text, $closingNameEnd);
        }

        $nameEnd = self::afterLiteral(Grammar::TAG_NAME, $text, $offset);

        return $nameEnd === null
            ? null
            : $this->tagToken($text, $start, $nameEnd);
    }

    /**
     * the closing tag whose name ends at the offset, or its defect
     */
    private static function closingToken(string $text, int $nameEnd): Token
    {
        $offset = self::afterLiteral(Grammar::SPACE, $text, $nameEnd)
            ?? $nameEnd;
        $end = self::afterLiteral(Grammar::END, $text, $offset);

        return $end === null
            ? new Token($offset, Defect::MissingEnd)
            : new Token($end, null);
    }

    /**
     * the self-closing or the opening tag that starts at the offset
     * and whose name `zminna` ends at the other, or its defect
     */
    private function tagToken(string $text, int $start, int $nameEnd): Token
    {
        $argumentsStart = self::afterWhitespace($text, $nameEnd);

        if ($argumentsStart === $nameEnd) {
            return new Token($nameEnd, Defect::MissingWhitespace);
        }

        $arguments = $this->arguments($text, $argumentsStart);

        if ($arguments instanceof Token) {
            return $arguments;
        }

        $selfClosingEnd = self::afterLiteral(
            self::SELF_CLOSING_END,
            $text,
            $arguments->end,
        );
        $end = $selfClosingEnd
            ?? self::afterLiteral(Grammar::END, $text, $arguments->end);

        if ($end === null) {
            return new Token($arguments->end, Defect::MissingEnd);
        }

        $source = $arguments->values[Grammar::SOURCE] ?? null;

        if ($source === null) {
            return new Token($end, Defect::MissingSource);
        }

        return new Token($end, new Tag(
            substr($text, $start, $end - $start),
            $source,
            $arguments->ofSource(),
            $selfClosingEnd === null,
            $arguments->values[Grammar::FORMAT] ?? null,
            $arguments->ofFormatter(),
        ));
    }

    /**
     * the arguments that start at the offset,
     * each `name=value` and separated by whitespace,
     * or the defect of the first one that is outside the grammar
     */
    private function arguments(string $text, int $offset): Arguments|Token
    {
        $values = [];

        while (($name = self::nameAt($text, $offset)) !== '') {
            $defect = $this->nameDefect($text, $offset, $name, $values);

            if ($defect !== null) {
                return new Token($offset, $defect);
            }

            $valueStart = $offset + strlen($name . Grammar::EQUALS_SIGN);
            $value = $name === Grammar::SOURCE || $name === Grammar::FORMAT
                ? $this->sourceAt($text, $valueStart)
                : ValueScanner::valueAt($this->grammar, $text, $valueStart);

            if ($value instanceof Token) {
                return $value;
            }

            $values[$name] = $value->text;
            $offset = $value->end;
        }

        if (
            !self::endsAt($text, $offset)
            && self::isNamedOutsideGrammar($text, $offset)
        ) {
            return new Token($offset, Defect::InvalidName);
        }

        return new Arguments($offset, $values);
    }

    /**
     * the defect of the argument of the name that starts at the offset,
     * up to its `=`, or null when it has none
     *
     * @param array<string, string> $values the arguments before it, by name
     */
    private function nameDefect(
        string $text,
        int $offset,
        string $name,
        array $values,
    ): ?Defect {
        $end = $offset + strlen($name);

        if (self::afterLiteral(Grammar::EQUALS_SIGN, $text, $end) === null) {
            return self::isNamedOutsideGrammar($text, $offset)
                ? Defect::InvalidName
                : Defect::MissingEqualsSign;
        }

        if (
            str_starts_with($name, Grammar::FORMAT_PREFIX)
            && !$this->grammar->acceptsArgumentName(
                substr($name, strlen(Grammar::FORMAT_PREFIX)),
            )
        ) {
            return Defect::InvalidName;
        }

        return isset($values[$name]) ? Defect::DuplicateArgument : null;
    }

    /**
     * whether a tag ends at the offset, or should: at the end of the text,
     * or where `/` or a parenthesis stands, which no source holds there,
     * so that what stands there is a defect of the end,
     * not of the source before it
     */
    private static function endsAt(string $text, int $offset): bool
    {
        return in_array(
            substr($text, $offset, 1),
            ['', Grammar::CLOSING_MARK, Grammar::END[0], Grammar::START[0]],
            true,
        );
    }

    /**
     * whether an argument of a name outside the grammar starts at the offset:
     * one character or more, and then `=` as the first of `NAME_STOPS`.
     * `(` is one of these too, so the name stays inside the text
     * that starts as a tag, and the scan stays linear
     */
    private static function isNamedOutsideGrammar(
        string $text,
        int $offset,
    ): bool {
        $length = strcspn($text, self::NAME_STOPS, $offset);

        return $length > 0
            && self::afterLiteral(
                Grammar::EQUALS_SIGN,
                $text,
                $offset + $length,
            ) !== null;
    }

    /**
     * the value of `source` or `format` that starts at the offset
     * with the whitespace after it, or its defect
     */
    private function sourceAt(string $text, int $offset): Value|Token
    {
        $source = self::sourceTextAt($text, $offset);
        $sourceEnd = $offset + strlen($source);
        $end = self::afterWhitespace($text, $sourceEnd);
        $isWhole = $end > $sourceEnd || self::endsAt($text, $sourceEnd);

        if (!$isWhole || !$this->grammar->acceptsSource($source)) {
            return new Token($offset, Defect::InvalidValue);
        }

        return new Value($source, $end);
    }

    /**
     * the text of a source that starts at the offset:
     * a part, and a second one after `/`,
     * so that the `/` of `/))` that follows stays apart
     */
    private static function sourceTextAt(string $text, int $offset): string
    {
        $source = self::spanAt($text, $offset, Grammar::PART_CHARACTERS);
        $nameOffset = self::afterLiteral(
            Grammar::SOURCE_SEPARATOR,
            $text,
            $offset + strlen($source),
        );

        if ($source === '' || $nameOffset === null) {
            return $source;
        }

        $name = self::spanAt($text, $nameOffset, Grammar::PART_CHARACTERS);

        return $name === ''
            ? $source
            : $source . Grammar::SOURCE_SEPARATOR . $name;
    }

    /**
     * the name of an argument that starts at the offset,
     * or '' when none does
     */
    private static function nameAt(string $text, int $offset): string
    {
        if (strspn($text, Grammar::NAME_START_CHARACTERS, $offset, 1) !== 1) {
            return '';
        }

        return self::spanAt($text, $offset, Grammar::NAME_CHARACTERS);
    }

    /**
     * the run of the characters that starts at the offset
     */
    private static function spanAt(
        string $text,
        int $offset,
        string $characters,
    ): string {
        return $offset < strlen($text)
            ? substr($text, $offset, strspn($text, $characters, $offset))
            : '';
    }

    /**
     * the offset after the whitespace that starts at the offset,
     * or the offset itself when none does.
     * whitespace is a space in any form that a value holds it in
     */
    private static function afterWhitespace(string $text, int $offset): int
    {
        $length = strlen($text);

        while ($offset < $length) {
            $character = Character::at($text, $offset);

            if ($character->text !== Grammar::SPACE) {
                break;
            }

            $offset = $character->end;
        }

        return $offset;
    }

    /**
     * the offset after the literal that stands at the offset,
     * or null where another text stands
     */
    private static function afterLiteral(
        string $literal,
        string $text,
        int $offset,
    ): ?int {
        $length = strlen($literal);

        return substr($text, $offset, $length) === $literal
            ? $offset + $length
            : null;
    }
}
