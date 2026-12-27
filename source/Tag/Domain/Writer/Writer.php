<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain\Writer;

use Polunich\Zminna\Tag\Domain\Grammar;
use Polunich\Zminna\Tag\Domain\Tag;

/**
 * writes tags as the scanner reads them
 *
 * @internal
 */
final class Writer
{
    private const SELF_CLOSING_END = Grammar::SPACE
        . Grammar::CLOSING_MARK
        . Grammar::END;

    /**
     * the characters that mean more than text in HTML,
     * in the value of an attribute or in a string of a script
     */
    private const MARKUP_CHARACTERS = '<>"\'`\\';

    /**
     * the self-closing tag of the source and the arguments
     *
     * @param array<string, string> $arguments the values by their names,
     *        the formatter and its arguments among them
     */
    public static function selfClosingTag(
        string $source,
        array $arguments,
    ): string {
        return self::upToEnd($source, $arguments) . self::SELF_CLOSING_END;
    }

    /**
     * the opening tag of the source and the arguments.
     * a `/` right before its end would make it a self-closing one,
     * so a space parts them
     *
     * @param array<string, string> $arguments the values by their names,
     *        the formatter and its arguments among them
     */
    public static function openingTag(string $source, array $arguments): string
    {
        $text = self::upToEnd($source, $arguments);

        return str_ends_with($text, Grammar::CLOSING_MARK)
            ? $text . Grammar::SPACE . Grammar::END
            : $text . Grammar::END;
    }

    /**
     * the tag as it may stand in any text: as its author wrote it,
     * or as this class writes it where that holds a character of markup,
     * since the text may stand in an attribute or a script,
     * where such a character would end the value
     */
    public static function escapedText(Tag $tag): string
    {
        if (strpbrk($tag->text(), self::MARKUP_CHARACTERS) === false) {
            return $tag->text();
        }

        return $tag->opensFallback()
            ? self::openingTag($tag->source(), self::argumentsOf($tag))
            : self::selfClosingTag($tag->source(), self::argumentsOf($tag));
    }

    /**
     * the opening tag (`escapedText()`) with the end of a self-closing one
     */
    public static function withSelfClosingEnd(Tag $openingTag): string
    {
        return substr(self::escapedText($openingTag), 0, -strlen(Grammar::END))
            . self::SELF_CLOSING_END;
    }

    /**
     * the arguments of the tag as this class takes them:
     * the values by their names,
     * the formatter and its arguments among them
     *
     * @return array<string, string>
     */
    public static function argumentsOf(Tag $tag): array
    {
        return self::withFormat(
            $tag->arguments(),
            $tag->format(),
            $tag->formatArguments(),
        );
    }

    /**
     * the arguments of a source as this class takes them:
     * after them the formatter, where the tag names one, and its arguments
     *
     * @param array<string, string> $arguments
     * @param array<string, string> $formatArguments by their names
     *        without the prefix
     *
     * @return array<string, string>
     */
    public static function withFormat(
        array $arguments,
        ?string $format,
        array $formatArguments,
    ): array {
        if ($format !== null) {
            $arguments[Grammar::FORMAT] = $format;
        }

        foreach ($formatArguments as $name => $value) {
            $arguments[Grammar::FORMAT_PREFIX . $name] = $value;
        }

        return $arguments;
    }

    /**
     * each way to write a closing tag, the shortest one first
     *
     * @return non-empty-list<string>
     */
    public static function closingTags(): array
    {
        $closingTags = [];

        foreach (['', Grammar::SPACE] as $beforeEnd) {
            foreach (['', Grammar::SPACE] as $afterStart) {
                $closingTags[] = Grammar::START
                    . $afterStart
                    . Grammar::CLOSING_MARK
                    . Grammar::TAG_NAME
                    . $beforeEnd
                    . Grammar::END;
            }
        }

        return $closingTags;
    }

    /**
     * @param array<string, string> $arguments
     */
    private static function upToEnd(string $source, array $arguments): string
    {
        $text = Grammar::START . Grammar::TAG_NAME;

        foreach ([Grammar::SOURCE => $source] + $arguments as $name => $value) {
            $text .= Grammar::SPACE
                . $name
                . Grammar::EQUALS_SIGN
                . ValueWriter::written($value);
        }

        return $text;
    }
}
