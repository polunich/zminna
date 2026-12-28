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

    /**
     * @return list<TranslationPlugin>
     */
    public function all(): array
    {
        return $this->plugins;
    }

    /**
     * whether the plugin is the one that answers for the site
     */
    public function isActive(TranslationPlugin $plugin): bool
    {
        return $this->withActive(
            static fn(?TranslationPlugin $active): bool => $active === $plugin,
        );
    }

    public function hasActive(): bool
    {
        return $this->withActive(
            static fn(?TranslationPlugin $plugin): bool => $plugin !== null,
        );
    }

    /**
     * the code of the locale that the active plugin shows the current
     * request in, or null where no plugin is active
     * or the active one leaves the locale to WordPress
     */
    public function pageLocaleCode(): ?Code
    {
        return $this->withActive(
            static fn(?TranslationPlugin $plugin): ?Code
                => $plugin?->pageLocaleCode(),
        );
    }

    /**
     * whether the active plugin takes the locale of the page
     * from a header of the request
     */
    public function takesLocaleFromHeader(): bool
    {
        return $this->withActive(
            static fn(?TranslationPlugin $plugin): bool
                => $plugin instanceof HeaderTranslationPlugin,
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
        return $this->withActive(
            static fn(?TranslationPlugin $plugin): ?array
                => $plugin?->locales(),
        );
    }

    /**
     * the text of the locale out of a stored text
     * that may hold its translations to several locales,
     * or the text as it is, where the active plugin keeps none in a text
     */
    public function textIn(Code $locale, string $text): string
    {
        return $this->withActive(
            static fn(?TranslationPlugin $plugin): string
                => $plugin instanceof MultilingualTextTranslationPlugin
                    ? $plugin->textIn($locale, $text)
                    : $text,
        );
    }

    /**
     * makes the call with the active plugin, or with null where none is,
     * and gives what it returns
     *
     * @template T
     *
     * @param \Closure(?TranslationPlugin): T $call
     *
     * @return T
     */
    public function withActive(\Closure $call): mixed
    {
        return $this->extensionCalls->make(
            fn(): mixed => $call($this->active()),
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
