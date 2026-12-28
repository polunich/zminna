<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * WPGlobus, which sets the locale of WordPress to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the enabled languages,
 * which the property `enabled_locale` of `WPGlobus::Config()` holds.
 *
 * a text holds its translations between marks such as `{:de}` and `{:}`
 *
 * @internal
 */
final readonly class WpGlobus implements MultilingualTextTranslationPlugin
{
    public function __construct(private PluginFunctions $functions) {}

    public function isActive(): bool
    {
        return $this->functions->has('WPGlobus::Config');
    }

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromCodes($this->setting('enabled_locale'));
    }

    /**
     * a missing translation is the text of the default language
     */
    public function textIn(Code $locale, string $text): string
    {
        $localesByLanguage = $this->setting('locale');
        $language = '';

        foreach (
            is_array($localesByLanguage) ? $localesByLanguage : [] as $key => $name
        ) {
            if (Code::tryFrom($name)?->equals($locale) === true) {
                $language = (string) $key;
            }
        }

        // for no language it takes the default one
        $translation = $this->functions
            ->call('WPGlobus_Core::text_filter', $text, $language);

        return is_string($translation) ? $translation : $text;
    }

    /**
     * the value of a public property of the configuration of WPGlobus,
     * or null where it has none of the name
     */
    private function setting(string $name): mixed
    {
        $config = $this->functions->call('WPGlobus::Config');

        return is_object($config)
            ? get_object_vars($config)[$name] ?? null
            : null;
    }
}
