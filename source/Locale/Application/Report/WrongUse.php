<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\Report;

use Polunich\Zminna\Shared\Application\Report\WrongUse as SharedWrongUse;

/**
 * a wrong use of the locales or of their hooks by a plugin or a theme.
 * each case names the arguments that come with it, in their order
 *
 * @internal
 */
enum WrongUse: string implements SharedWrongUse
{
    /**
     * the locales are read before the end of the action `init`;
     * no arguments
     */
    case EarlyRead = 'early_read';

    /**
     * the filter `zminna_page_locale` returned what names no locale:
     * no `Locale`, no `SiteLocale` and no identifier of a locale;
     * its type, or the text as JSON writes it
     */
    case InvalidPageLocale = 'invalid_page_locale';

    /** the filter `zminna_locales` returned no array; its type */
    case NonArrayLocales = 'non_array_locales';

    /**
     * the filter `zminna_locales` returned an entry that is no `SiteLocale`;
     * its type
     */
    case InvalidLocalesEntry = 'invalid_locales_entry';

    /**
     * the filter `zminna_locales` returned a locale
     * that an entry before it holds; the identifier of the locale
     */
    case RepeatedLocalesEntry = 'repeated_locales_entry';

    public function code(): string
    {
        return $this->value;
    }
}
