<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Domain;

/**
 * the locale that the values of a page are read and formatted in,
 * and whether WordPress loaded that locale for the request
 *
 * @api
 */
final readonly class PageLocale
{
    /**
     * the identifier of the locale that is built into WordPress:
     * WordPress is written in it, shows a request in it
     * where it holds no translation, and needs no language pack for it
     */
    private const BUILT_IN_IDENTIFIER = 'en-US';

    /**
     * @api
     *
     * @param bool $isLoadedByWordPress whether WordPress loaded the locale
     *        for the request
     */
    public function __construct(
        private Locale $locale,
        private bool $isLoadedByWordPress,
    ) {}

    /**
     * the page locale of the locale that is built into WordPress,
     * as one that WordPress did not load for the request
     *
     * @internal
     */
    public static function builtIntoWordPress(): self
    {
        return new self(
            Locale::fromIdentifier(self::BUILT_IN_IDENTIFIER),
            isLoadedByWordPress: false,
        );
    }

    public function locale(): Locale
    {
        return $this->locale;
    }

    /**
     * the page locale of the locale in the same request:
     * this one where the locale is its own;
     * otherwise the locale as one that WordPress did not load,
     * since WordPress loads one locale alone for a request
     *
     * @internal
     */
    public function withLocale(Locale $locale): self
    {
        return $this->locale->equals($locale)
            ? $this
            : new self($locale, isLoadedByWordPress: false);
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
