<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tag\Domain;

/**
 * the grammar of a tag: what it is written with, its source
 * and its formatter, and the names and values of its arguments
 *
 * @internal
 */
final class Grammar
{
    public const START = '((';

    public const END = '))';

    public const TAG_NAME = 'zminna';

    /**
     * the mark of a tag that closes: before the name of a closing tag,
     * and before the end of a self-closing one
     */
    public const CLOSING_MARK = '/';

    /**
     * stands between the name of an argument and its value
     */
    public const EQUALS_SIGN = '=';

    /**
     * the space that stands between the parts of a tag,
     * and that a tag may hold once after its start
     * and a closing tag once before its end
     */
    public const SPACE = ' ';

    /**
     * joins the two parts of the name of a custom source
     */
    public const SOURCE_SEPARATOR = '/';

    /**
     * the argument that names the source of a tag
     */
    public const SOURCE = 'source';

    /**
     * the argument that names the formatter of a tag,
     * whose value follows the grammar of a source
     */
    public const FORMAT = 'format';

    /**
     * the prefix of the arguments of a tag that its formatter gets,
     * under their names without the prefix
     */
    public const FORMAT_PREFIX = 'format_';

    public const NAME_START_CHARACTERS = 'abcdefghijklmnopqrstuvwxyz';

    public const NAME_CHARACTERS = self::NAME_START_CHARACTERS . '0123456789_';

    /**
     * the characters of a part of a source
     */
    public const PART_CHARACTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'
        . 'abcdefghijklmnopqrstuvwxyz0123456789_-';

    /**
     * the characters, as a class of a pattern, of a word
     * that starts an argument where whitespace stands before it
     * and `=` after it: those of a name,
     * and those of a word that its author took for a name
     */
    public const ARGUMENT_WORD_CHARACTERS = '[\p{L}\p{M}\p{N}_-]';

    /**
     * the word that `capital_P_dangit()` writes with a capital `P`
     */
    public const REWRITTEN_WORD = 'Wordpress';

    /**
     * what no value is or holds: an empty text, a control character,
     * a space at an end or after another one,
     * and the spaces that a tag reads as a plain one.
     * `preg_match()` gives false for a text outside UTF-8,
     * which is neither a match nor none
     */
    private const OUTSIDE_VALUES
        = '/[\p{Cc}\x{A0}\x{200B}]|\A(?: |\z)|  | \z/u';

    /**
     * a number of a source, an `x` and another number,
     * which `wptexturize` turns into a product:
     * each is a whole word but for the `x`, and the first is no single zero
     */
    private const PRODUCT = '/(?<!\w)(?!0x)\d++x\d++(?!\w)/';

    /**
     * whether the text can be the source of a tag:
     * one part for a built-in source,
     * two parts joined by `/` for a custom one
     */
    public function acceptsSource(string $text): bool
    {
        $parts = explode(self::SOURCE_SEPARATOR, $text);

        if (count($parts) > 2) {
            return false;
        }

        foreach ($parts as $part) {
            if (
                $part === ''
                || strspn($part, self::PART_CHARACTERS) !== strlen($part)
            ) {
                return false;
            }
        }

        return !$this->refuses($text);
    }

    /**
     * whether the text can be the name of an argument:
     * a lowercase letter, then lowercase letters, digits and `_`
     */
    public function acceptsArgumentName(string $text): bool
    {
        return strspn($text, self::NAME_START_CHARACTERS, 0, 1) === 1
            && strspn($text, self::NAME_CHARACTERS) === strlen($text);
    }

    /**
     * whether the text can be the name of an argument that a source gets
     */
    public function acceptsSourceArgumentName(string $text): bool
    {
        return $this->acceptsArgumentName($text) && !$this->reservesName($text);
    }

    /**
     * whether the grammar reserves the name of an argument for the source,
     * the formatter or an argument of the formatter of a tag,
     * so that the source never gets it
     */
    public function reservesName(string $name): bool
    {
        return $name === self::SOURCE
            || $name === self::FORMAT
            || str_starts_with($name, self::FORMAT_PREFIX);
    }

    /**
     * whether the text can be the value of an argument:
     * a text in UTF-8, not empty, without what `OUTSIDE_VALUES` lists
     * and without a character reference of HTML,
     * since a tag reads one as its character
     */
    public function acceptsValue(string $text): bool
    {
        return preg_match(self::OUTSIDE_VALUES, $text) === 0
            && html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')
                === $text;
    }

    /**
     * whether the source holds a sequence that WordPress rewrites
     * in some places and not in others:
     * `--`, a product of numbers and `Wordpress`
     */
    private function refuses(string $source): bool
    {
        return str_contains($source, '--')
            || str_contains($source, self::REWRITTEN_WORD)
            || preg_match(self::PRODUCT, $source) === 1;
    }
}
