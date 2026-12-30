<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

/**
 * a locale that the site shows its pages in,
 * and whether WordPress translates those pages itself.
 * the locales of a site hold each locale once
 *
 * @api
 */
final readonly class SiteLocale
{
    /**
     * @api
     *
     * @param bool $isTranslatedByWordPress whether WordPress translates
     *        the pages in the locale itself
     */
    public function __construct(
        private Locale $locale,
        private bool $isTranslatedByWordPress,
    ) {}

    public function locale(): Locale
    {
        return $this->locale;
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
