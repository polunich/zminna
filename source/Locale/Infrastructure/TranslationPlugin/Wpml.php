<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * WPML, through the filters that it documents:
 * its locales are those of the languages of `wpml_active_languages`,
 * each named by its `default_locale`,
 * and the locale of the page is that of the language
 * that `wpml_current_language` names.
 *
 * WPML does not document whether it sets the locale of WordPress;
 * its locales count as translated by WordPress, as those of the plugins
 * that keep the translations of a language in WordPress do
 *
 * @internal
 */
final readonly class Wpml implements TranslationPlugin
{
    public function isActive(): bool
    {
        return has_filter('wpml_current_language') !== false;
    }

    public function pageLocaleCode(): ?Code
    {
        // the filter is the API of WPML
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
        $language = apply_filters('wpml_current_language', null);
        $languages = self::activeLanguages();

        if (
            !is_string($language)
            || !is_array($languages[$language] ?? null)
        ) {
            return null;
        }

        return Code::tryFrom(
            $languages[$language]['default_locale'] ?? null,
        );
    }

    public function locales(): ?array
    {
        return PluginLocales::fromEntries(
            'default_locale',
            self::activeLanguages(),
        );
    }

    /**
     * the active languages by their codes, or null for no list;
     * those without a translation of the current page are among them
     *
     * @return array<mixed>|null
     */
    private static function activeLanguages(): ?array
    {
        $languages = apply_filters(
            // the filter is the API of WPML
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
            'wpml_active_languages',
            null,
            ['skip_missing' => 0],
        );

        return is_array($languages) ? $languages : null;
    }
}
