<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain\Identifier;

/**
 * the kinds of subtags of a Unicode locale identifier
 * and the words that its grammar fixes, as UTS #35 gives them
 * (https://www.unicode.org/reports/tr35/#Unicode_locale_identifier).
 * each check takes a subtag in lower case.
 * the letters and digits are those of ASCII, whatever locale PHP is set to
 *
 * @internal
 */
final class Grammar
{
    /**
     * what stands between two subtags in the BCP 47 form,
     * and joins the subtags of a type or of a value of several
     */
    public const SEPARATOR = '-';

    /**
     * what stands between two subtags in the CLDR form;
     * a text is read with either separator
     */
    public const CLDR_SEPARATOR = '_';

    /** the language of an identifier that names none */
    public const UNDETERMINED_LANGUAGE = 'und';

    /**
     * the language identifier that names no language, script,
     * region or variant, which the CLDR form writes for `und`
     */
    public const ROOT = 'root';

    /** the letter of the extension of the attributes and the keywords */
    public const UNICODE_SINGLETON = 'u';

    /** the letter of the extension of a transformed content */
    public const TRANSFORM_SINGLETON = 't';

    /** the letter of the private use */
    public const PRIVATE_USE_SINGLETON = 'x';

    /** the type that a key without a type has, which a text leaves out */
    public const TYPE_OF_A_BARE_KEY = 'true';

    private const LETTERS = 'abcdefghijklmnopqrstuvwxyz';

    private const DIGITS = '0123456789';

    private const LETTERS_AND_DIGITS = self::LETTERS . self::DIGITS;

    /** the most letters and digits that a subtag of any kind has */
    private const MAX_LENGTH = 8;

    /**
     * a subtag of any kind: `alphanum{1,8}`
     */
    public static function isSubtag(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 1);
    }

    /**
     * `unicode_language_subtag = alpha{2,3} | alpha{5,8}`
     */
    public static function isLanguage(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS, 2, 3)
            || self::isOf($subtag, self::LETTERS, 5);
    }

    /**
     * `unicode_script_subtag = alpha{4}`
     */
    public static function isScript(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS, 4, 4);
    }

    /**
     * `unicode_region_subtag = (alpha{2} | digit{3})`
     */
    public static function isRegion(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS, 2, 2)
            || self::isOf($subtag, self::DIGITS, 3, 3);
    }

    /**
     * `unicode_variant_subtag = (alphanum{5,8} | digit alphanum{3})`
     */
    public static function isVariant(string $subtag): bool
    {
        if (self::isOf($subtag, self::LETTERS_AND_DIGITS, 5)) {
            return true;
        }

        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 4, 4)
            && self::isOf($subtag[0], self::DIGITS, 1, 1);
    }

    /**
     * the letter or the digit that starts an extension or the private use
     */
    public static function isSingleton(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 1, 1);
    }

    /**
     * `ukey = alphanum alpha`
     */
    public static function isUnicodeKey(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 2, 2)
            && self::isOf($subtag[1], self::LETTERS, 1, 1);
    }

    /**
     * `tkey = alpha digit`
     */
    public static function isTransformKey(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 2, 2)
            && self::isOf($subtag[0], self::LETTERS, 1, 1)
            && self::isOf($subtag[1], self::DIGITS, 1, 1);
    }

    /**
     * a subtag of an attribute, of the type of a key
     * or of the value of a field: `alphanum{3,8}`
     */
    public static function isValue(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 3);
    }

    /**
     * the type of a key, its subtags joined by `-`:
     * `uvalue = alphanum{3,8} (sep alphanum{3,8})*`
     */
    public static function isUnicodeType(string $type): bool
    {
        foreach (explode(self::SEPARATOR, $type) as $subtag) {
            if (!self::isValue($subtag)) {
                return false;
            }
        }

        return true;
    }

    /**
     * a subtag of an extension other than `t` and `u`: `alphanum{2,8}`
     */
    public static function isOtherExtensionSubtag(string $subtag): bool
    {
        return self::isOf($subtag, self::LETTERS_AND_DIGITS, 2);
    }

    private static function isOf(
        string $subtag,
        string $characters,
        int $minimumLength,
        int $maximumLength = self::MAX_LENGTH,
    ): bool {
        $length = strlen($subtag);

        return $length >= $minimumLength
            && $length <= $maximumLength
            && strspn($subtag, $characters) === $length;
    }
}
