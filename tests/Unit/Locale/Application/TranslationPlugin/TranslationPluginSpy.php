<?php

declare(strict_types=1);

namespace Polunich\Zminna\Tests\Unit\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;

/**
 * answers as a translation plugin would, from its properties,
 * and counts the calls
 */
final class TranslationPluginSpy implements TranslationPlugin
{
    public int $pageLocaleCodeCallCount = 0;

    public int $localesCallCount = 0;

    /**
     * what runs while the plugin answers with the locale of the page
     *
     * @var (\Closure(): void)|null
     */
    public ?\Closure $pageLocaleCodeListener = null;

    /**
     * @param list<SiteLocale>|null $locales
     */
    public function __construct(
        public bool $isActive = true,
        public ?string $pageLocaleCode = null,
        public ?array $locales = null,
    ) {}

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function pageLocaleCode(): ?Code
    {
        $this->pageLocaleCodeCallCount++;

        if ($this->pageLocaleCodeListener !== null) {
            ($this->pageLocaleCodeListener)();
        }

        return $this->pageLocaleCode === null
            ? null
            : Code::from($this->pageLocaleCode);
    }

    public function locales(): ?array
    {
        $this->localesCallCount++;

        return $this->locales;
    }
}
