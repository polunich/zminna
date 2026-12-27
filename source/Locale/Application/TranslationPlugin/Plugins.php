<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Application\TranslationPlugin;

use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Domain\SiteLocale;
use Polunich\Zminna\Shared\Application\ExtensionCalls;

/**
 * the supported translation plugins, in a fixed order:
 * the first active one answers for the site.
 * each answer comes through `ExtensionCalls`
 *
 * @internal
 */
final readonly class Plugins
{
    /**
     * @param list<TranslationPlugin> $plugins
     */
    public function __construct(
        private array $plugins,
        private ExtensionCalls $extensionCalls,
    ) {}

    public function hasActive(): bool
    {
        return $this->extensionCalls->make(
            fn(): bool => $this->active() !== null,
        );
    }

    /**
     * the code of the locale that the active plugin shows the current
     * request in, or null where no plugin is active
     * or the active one leaves the locale to WordPress
     */
    public function pageLocaleCode(): ?Code
    {
        return $this->extensionCalls->make(
            fn(): ?Code => $this->active()?->pageLocaleCode(),
        );
    }

    /**
     * whether the active plugin takes the locale of the page
     * from a header of the request
     */
    public function takesLocaleFromHeader(): bool
    {
        return $this->extensionCalls->make(
            fn(): bool => $this->active() instanceof HeaderTranslationPlugin,
        );
    }

    /**
     * the locales that the active plugin shows the site in,
     * or null where no plugin is active or the active one
     * offers no list of them
     *
     * @return list<SiteLocale>|null
     */
    public function locales(): ?array
    {
        return $this->extensionCalls->make(
            fn(): ?array => $this->active()?->locales(),
        );
    }

    private function active(): ?TranslationPlugin
    {
        foreach ($this->plugins as $plugin) {
            if ($plugin->isActive()) {
                return $plugin;
            }
        }

        return null;
    }
}
