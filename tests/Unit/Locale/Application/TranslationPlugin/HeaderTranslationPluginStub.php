<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\HeaderTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;

/**
 * a plugin that takes the locale from the header that the test names,
 * and gives the locale code that the test finds in it
 */
final readonly class HeaderTranslationPluginStub implements HeaderTranslationPlugin
{
    public function __construct(
        private string $localeHeader,
        private bool $isActive = true,
        private ?string $pageLocaleCode = null,
    ) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocaleCode(): ?Code
    {
        return $this->pageLocaleCode === null
            ? null
            : Code::from($this->pageLocaleCode);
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
