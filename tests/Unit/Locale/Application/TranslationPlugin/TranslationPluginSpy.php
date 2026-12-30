<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * answers as a translation plugin would, from its properties,
 * and counts the calls
 */
final class TranslationPluginSpy implements TranslationPlugin
{
    public int $pageLocaleCallCount = 0;

    public int $localesCallCount = 0;

    /**
     * what runs while the plugin answers with the locale of the page
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $pageLocaleListener = null;

    /**
     * @param list<SiteLocale>|null $locales
     */
    public function __construct(
        public bool $isActive = true,
        public ?string $pageLocale = null,
        public ?array $locales = null,
    ) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocale(): ?Locale
    {
        $this->pageLocaleCallCount++;

        if ($this->pageLocaleListener !== null) {
            ($this->pageLocaleListener)();
        }

        return $this->pageLocale === null
            ? null
            : Locale::fromIdentifier($this->pageLocale);
    }

    public function locales(): ?array
    {
        $this->localesCallCount++;

        return $this->locales;
    }
}
