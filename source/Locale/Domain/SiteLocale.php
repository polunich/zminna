<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

/**
 * a locale that the site shows its pages in:
 * its code, and whether WordPress translates those pages itself.
 * the locales of a site hold each code once
 *
 * @api
 */
final readonly class SiteLocale
{
    private Code $code;

    /**
     * @api
     *
     * @param string $code the code of the locale, such as `uk`, `de_DE`
     *        or `pt-BR`: letters, then parts of letters and digits
     *        after `_` or `-`, in any case
     * @param bool $isTranslatedByWordPress whether WordPress translates
     *        the pages in the locale itself
     *
     * @throws \InvalidArgumentException when the text is no locale code
     */
    public function __construct(
        string $code,
        private bool $isTranslatedByWordPress,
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
     * whether WordPress itself translates the pages in the locale,
     * by its own translations and those of plugins and themes;
     * false where a plugin translates the output
     * after WordPress renders it, as Weglot does
     */
    public function isTranslatedByWordPress(): bool
    {
        return $this->isTranslatedByWordPress;
    }
}
