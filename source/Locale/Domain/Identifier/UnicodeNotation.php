<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain\Identifier;

/**
 * a form of the Unicode locale identifier of UTS #35
 * (https://www.unicode.org/reports/tr35/#Unicode_locale_identifier).
 * it reads every well-formed one, in either form: with `-` or `_`,
 * in any case, with `root`, and with a script in the first place.
 * it writes the subtags in their canonical order,
 * joined by the separator of its form
 *
 * @internal
 */
final readonly class UnicodeNotation implements Notation
{
    /**
     * @param string $separator what stands between two subtags
     * @param string $root what stands for the language
     *        where the identifier names no language, script, region or variant
     */
    private function __construct(
        private string $separator,
        private string $root,
    ) {}

    /**
     * the BCP 47 form, such as `th-TH-u-ca-gregory`
     */
    public static function bcp47(): self
    {
        return new self(Grammar::SEPARATOR, Grammar::UNDETERMINED_LANGUAGE);
    }

    /**
     * the CLDR form, such as `th_TH_u_ca_gregory`
     */
    public static function cldr(): self
    {
        return new self(Grammar::CLDR_SEPARATOR, Grammar::ROOT);
    }

    public function subtagsOf(string $text): ?Subtags
    {
        $reader = Reader::of($text);
        $languageIdentifier = $reader?->readLanguageIdentifier();

        if ($reader === null || $languageIdentifier === null) {
            return null;
        }

        return $reader->readExtensions($languageIdentifier);
    }

    public function textOf(Subtags $subtags): string
    {
        $inOrder = $subtags->inOrder();

        if ($subtags->languageSubtags() === [Grammar::UNDETERMINED_LANGUAGE]) {
            $inOrder[0] = $this->root;
        }

        return implode($this->separator, $inOrder);
    }
}
