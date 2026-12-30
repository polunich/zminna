<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

use Polunich\Zminna\Locale\Domain\Identifier\Notation;
use Polunich\Zminna\Locale\Domain\Identifier\UnicodeNotation;
use Polunich\Zminna\Locale\Domain\Identifier\WordPressNotation;

/**
 * the standard that defines the identifier of a locale,
 * the text that names the locale
 *
 * @api
 */
enum IdentifierStandard: string
{
    /**
     * the Unicode BCP 47 locale identifier of UTS #35,
     * such as `de-DE`, `zh-Hant-TW` and `th-TH-u-ca-gregory`,
     * which is a language tag of BCP 47 as well
     */
    case Bcp47 = 'bcp47';

    /**
     * the Unicode CLDR locale identifier of UTS #35,
     * such as `de_DE`, `zh_Hant_TW` and `th_TH_u_ca_gregory`,
     * with `root` for a locale without a language, a script,
     * a region and a variant
     */
    case Cldr = 'cldr';

    /**
     * the name of a language pack of WordPress,
     * such as `de_DE`, `de_DE_formal` and `pt_PT_ao90`:
     * what `get_locale()` returns.
     * it names the language, the script, the region, the variants
     * and the private use of a locale, and none of its extensions
     */
    case WordPress = 'wordpress';

    /**
     * how the standard writes an identifier, and reads it
     *
     * @internal
     */
    public function notation(): Notation
    {
        return match ($this) {
            self::Bcp47 => UnicodeNotation::bcp47(),
            self::Cldr => UnicodeNotation::cldr(),
            self::WordPress => new WordPressNotation(),
        };
    }
}
