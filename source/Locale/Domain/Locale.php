<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

/**
 * the locale that values are read and formatted in:
 * its code, and whether WordPress loaded it for the request
 *
 * @api
 */
final readonly class Locale
{
    private Code $code;

    /**
     * @api
     *
     * @param string $code the code of the locale, such as `uk`, `de_DE`
     *        or `pt-BR`: letters, then parts of letters and digits
     *        after `_` or `-`, in any case
     * @param bool $isLoadedByWordPress whether WordPress loaded the locale
     *        for the request
     *
     * @throws \InvalidArgumentException when the text is no locale code
     */
    public function __construct(
        string $code,
        private bool $isLoadedByWordPress,
    ) {
        $this->code = Code::from($code);
    }

    /**
     * the code of the locale as WordPress and ICU write it,
     * such as `uk`, `de_DE`, `de_DE_formal` or `sr_Latn`,
     * whichever way the locale was named
     */
    public function code(): string
    {
        return $this->code->text();
    }

    /**
     * whether WordPress loaded the locale for the request:
     * where true, `$wp_locale`, `wp_date()`
     * and the translations of plugins are in it;
     * where false, they are in another locale,
     * as on a page that a plugin translates after WordPress renders it,
     * and the data of this one come from elsewhere,
     * such as from ICU through intl
     */
    public function isLoadedByWordPress(): bool
    {
        return $this->isLoadedByWordPress;
    }
}
