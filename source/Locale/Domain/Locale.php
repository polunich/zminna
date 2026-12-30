<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

use Polunich\Zminna\Locale\Domain\Identifier\Grammar;
use Polunich\Zminna\Locale\Domain\Identifier\Subtags;
use Polunich\Zminna\Shared\Domain\MessageValue;

/**
 * a locale: the parts that a Unicode locale identifier of UTS #35 names
 * (https://www.unicode.org/reports/tr35/#Unicode_locale_identifier),
 * a language, a script, a region and variants, then the extensions:
 * the attributes and the keywords of `u`,
 * the language and the fields of `t`,
 * the other extensions and the private use.
 *
 * a locale is a value: it does not change,
 * and two locales are equal where their identifiers are.
 * its identifier is well-formed and in one form,
 * whichever way the locale was named:
 * the script with a capital first letter, the region in upper case,
 * every other subtag in lower case, and the variants, the attributes,
 * the keys and the extensions in the order of the alphabet.
 * no registry is asked whether a subtag exists,
 * and no subtag is replaced by another: `iw` and `he` are two locales
 *
 * @api
 */
final readonly class Locale
{
    /**
     * @param Subtags $subtags the parts of the locale,
     *        which a notation reads from an identifier
     */
    private function __construct(private Subtags $subtags) {}

    /**
     * the locale that the text names by the standard
     *
     * @param string $identifier the text that names the locale,
     *        such as `uk`, `de-DE` or `zh-Hant-TW`
     * @param IdentifierStandard $standard the standard that the text follows.
     *        each standard reads `-` and `_` between the subtags alike,
     *        and letters of either case
     *
     * @throws \InvalidArgumentException
     *         when the text is no well-formed identifier of a locale
     */
    public static function fromIdentifier(
        string $identifier,
        IdentifierStandard $standard = IdentifierStandard::Bcp47,
    ): self {
        $locale = self::tryFromIdentifier($identifier, $standard);

        if ($locale === null) {
            throw new \InvalidArgumentException(sprintf(
                'the text %s is no locale identifier. a locale identifier is subtags of letters and digits joined by "-" or "_": a language, then a script, a region, variants and extensions, such as "de-DE" or "zh-Hant-TW".',
                json_encode($identifier, MessageValue::FLAGS),
            ));
        }

        return $locale;
    }

    /**
     * the locale that the text names by the standard,
     * or null for a value that is no text and for a text that names no locale
     *
     * @internal
     */
    public static function tryFromIdentifier(
        mixed $identifier,
        IdentifierStandard $standard = IdentifierStandard::Bcp47,
    ): ?self {
        if (!is_string($identifier)) {
            return null;
        }

        $subtags = $standard->notation()->subtagsOf($identifier);

        return $subtags === null ? null : new self($subtags);
    }

    /**
     * the language, such as `de`, or `und` where the locale names none
     */
    public function language(): string
    {
        return $this->subtags->language;
    }

    /**
     * whether the locale names a language:
     * false where `language()` gives `und`
     *
     * @internal
     */
    public function hasLanguage(): bool
    {
        return $this->subtags->language !== Grammar::UNDETERMINED_LANGUAGE;
    }

    /**
     * the script, such as `Hant`, or null where the locale names none
     */
    public function script(): ?string
    {
        return $this->subtags->script;
    }

    /**
     * the region, such as `TW` or `419`,
     * or null where the locale names none
     */
    public function region(): ?string
    {
        return $this->subtags->region;
    }

    /**
     * the variants, such as `fonipa`
     *
     * @return list<string>
     */
    public function variants(): array
    {
        return $this->subtags->variants;
    }

    /**
     * the attributes of the extension `u`
     *
     * @return list<string>
     */
    public function unicodeAttributes(): array
    {
        return $this->subtags->unicodeAttributes;
    }

    /**
     * the keywords of the extension `u`: the type of each key,
     * such as `gregory` of the key `ca`.
     * a key without a type has the type `true`,
     * and the subtags of a type of several are joined by `-`
     *
     * @return array<string, string>
     */
    public function unicodeKeywords(): array
    {
        return $this->subtags->unicodeKeywords;
    }

    /**
     * the type of the key of the extension `u`,
     * such as `latn` of the key `nu`,
     * or null where the locale has no such key
     *
     * @param string $key the key, in either case
     */
    public function unicodeType(string $key): ?string
    {
        return $this->subtags->unicodeKeywords[strtolower($key)] ?? null;
    }

    /**
     * the language of the extension `t`, such as `en` of `ja-t-en`,
     * with its script, region and variants,
     * or null where the locale names none
     */
    public function transformLanguage(): ?self
    {
        $language = $this->subtags->transformLanguage;

        return $language === null ? null : new self($language);
    }

    /**
     * the fields of the extension `t`: the value of each key,
     * such as `hybrid` of the key `h0`.
     * the subtags of a value of several are joined by `-`
     *
     * @return array<string, string>
     */
    public function transformFields(): array
    {
        return $this->subtags->transformFields;
    }

    /**
     * the subtags of each extension but `t` and `u`,
     * by the letter or the digit of the extension
     *
     * @return array<array-key, list<string>>
     */
    public function otherExtensions(): array
    {
        return $this->subtags->otherExtensions;
    }

    /**
     * the subtags of the private use, those after `x`
     *
     * @return list<string>
     */
    public function privateUse(): array
    {
        return $this->subtags->privateUse;
    }

    /**
     * the text that names the locale by the standard:
     * `zh-Hant-TW` by `IdentifierStandard::Bcp47`,
     * `zh_Hant_TW` by `IdentifierStandard::Cldr`
     * and by `IdentifierStandard::WordPress`
     */
    public function identifier(
        IdentifierStandard $standard = IdentifierStandard::Bcp47,
    ): string {
        return $standard->notation()->textOf($this->subtags);
    }

    public function equals(self $other): bool
    {
        return $this->identifier() === $other->identifier();
    }

    /**
     * the locale with the type of the key of the extension `u`,
     * in place of the type that the locale has for the key:
     * `ar-EG-u-nu-latn` of `ar-EG` with the key `nu` and the type `latn`
     *
     * @param string $key a letter or a digit, then a letter
     * @param string $type subtags of three to eight letters and digits,
     *        joined by `-`; `true` for a key without a type
     *
     * @throws \InvalidArgumentException
     *         when the key or the type is not well-formed
     */
    public function withUnicodeKeyword(string $key, string $type): self
    {
        $lowerKey = strtolower($key);
        $lowerType = strtolower($type);

        if (
            !Grammar::isUnicodeKey($lowerKey)
            || !Grammar::isUnicodeType($lowerType)
        ) {
            throw new \InvalidArgumentException(sprintf(
                'the key %s with the type %s is no keyword of a locale. a key is a letter or a digit, then a letter, and a type is subtags of three to eight letters and digits joined by "-", such as "nu" and "latn".',
                json_encode($key, MessageValue::FLAGS),
                json_encode($type, MessageValue::FLAGS),
            ));
        }

        return new self(
            $this->subtags->withUnicodeKeyword($lowerKey, $lowerType),
        );
    }

    /**
     * the locale without the key of the extension `u` and its type:
     * `ar-EG` of `ar-EG-u-nu-latn` with the key `nu`,
     * and the same locale where it has no such key
     *
     * @param string $key the key, in either case
     *
     * @internal
     */
    public function withoutUnicodeKeyword(string $key): self
    {
        return new self(
            $this->subtags->withoutUnicodeKeyword(strtolower($key)),
        );
    }
}
