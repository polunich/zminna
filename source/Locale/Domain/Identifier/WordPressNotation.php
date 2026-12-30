<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain\Identifier;

/**
 * the names that WordPress gives its language packs,
 * such as `de_DE`, `de_DE_formal` and `sr_RS`.
 * a name is a Unicode locale identifier, with two additions:
 * a variant may stand in a spelling of WordPress,
 * and a part after the language, the script, the region and the variants
 * that starts no extension belongs, with all after it, to the private use,
 * so that every name names a locale
 *
 * @internal
 */
final readonly class WordPressNotation implements Notation
{
    /**
     * the variants that WordPress spells in a way that is no variant subtag,
     * by that spelling:
     * the variant of the IANA Language Subtag Registry for the same thing
     */
    private const VARIANTS = [
        // the Portuguese orthographic agreement of 1990, in `pt_PT_ao90`
        'ao90' => 'ao1990',
    ];

    private const SEPARATOR = '_';

    public function subtagsOf(string $text): ?Subtags
    {
        $reader = Reader::of($text);
        $languageIdentifier = $reader?->readLanguageIdentifier(self::VARIANTS);

        if ($reader === null || $languageIdentifier === null) {
            return null;
        }

        $next = $reader->next();

        if ($next === null || Grammar::isSingleton($next)) {
            return $reader->readExtensions($languageIdentifier);
        }

        return new Subtags(
            $languageIdentifier->language,
            $languageIdentifier->script,
            $languageIdentifier->region,
            $languageIdentifier->variants,
            privateUse: $reader->readRest(),
        );
    }

    /**
     * the name of the language pack that the locale belongs to:
     * its language, script, region and variants, then its private use.
     * a name has no place for an extension, so none is written
     */
    public function textOf(Subtags $subtags): string
    {
        $spellings = array_flip(self::VARIANTS);
        $spelled = new Subtags(
            $subtags->language,
            $subtags->script,
            $subtags->region,
            array_map(
                static fn(string $variant): string
                    => $spellings[$variant] ?? $variant,
                $subtags->variants,
            ),
        );

        return implode(
            self::SEPARATOR,
            [...$spelled->languageSubtags(), ...$subtags->privateUse],
        );
    }
}
