<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;

/**
 * a plugin that takes the locale from a header of the request:
 * it names the header and gives the locale that the test sets
 */
final readonly class HeaderTranslationPluginStub implements HeaderTranslationPlugin
{
    public function __construct(
        private string $localeHeader,
        private bool $isActive = true,
        private ?string $pageLocale = null,
    ) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocale(): ?Locale
    {
        return $this->pageLocale === null
            ? null
            : Locale::fromIdentifier($this->pageLocale);
    }

    public function locales(): ?array
    {
        return null;
    }

    public function localeHeader(): string
    {
        return $this->localeHeader;
    }
}
