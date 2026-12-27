<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application;

use Polunich\Zminna\Locale\Application\Hooks;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * answers through the filters of the locales as a site would,
 * from its properties, and records what they are given
 */
final class HooksSpy implements Hooks
{
    /**
     * what the filter `zminna_page_locale` returns
     * for the locale that it gets,
     * or null where it returns that locale
     *
     * @var (\Closure(Locale): mixed)|null
     */
    public ?\Closure $pageLocale = null;

    /**
     * @var list<Locale>
     */
    public array $pageLocaleArguments = [];

    /**
     * what the filter `zminna_locales` returns for the locales that it gets,
     * or null where it returns those locales
     *
     * @var (\Closure(list<SiteLocale>): mixed)|null
     */
    public ?\Closure $locales = null;

    /**
     * @var list<list<SiteLocale>>
     */
    public array $localesArguments = [];

    public function pageLocale(Locale $locale): mixed
    {
        $this->pageLocaleArguments[] = $locale;

        return $this->pageLocale === null
            ? $locale
            : ($this->pageLocale)($locale);
    }

    public function locales(array $locales): mixed
    {
        $this->localesArguments[] = $locales;

        return $this->locales === null
            ? $locales
            : ($this->locales)($locales);
    }
}
