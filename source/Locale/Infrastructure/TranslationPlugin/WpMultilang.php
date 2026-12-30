<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Domain\LocaleMatcher;
use Polunich\Zminna\Locale\Infrastructure\LocaleNames;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * WP Multilang, which sets the locale of WordPress
 * to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the enabled languages of `wpm_get_languages()`.
 *
 * a text holds its translations between marks such as `[:de]`,
 * and WP Multilang takes the one of the request out of it
 * as WordPress reads a term or a meta value,
 * where its settings name the taxonomy, the post type or the meta key
 *
 * @internal
 */
final readonly class WpMultilang implements MultilingualTextTranslationPlugin, ObjectReadTranslationPlugin
{
    /**
     * the key under which a language holds the name
     * that WordPress has for its locale
     */
    private const LOCALE_KEY = 'translation';

    /**
     * settings that name no taxonomy, no post type and no meta key
     */
    private ReadFilterValues $readFilterValues;

    public function __construct(
        private PluginFunctions $functions,
        HookCallbacks $hookCallbacks,
    ) {
        $values = [
            'wpm_taxonomies_config' => [],
            'wpm_posts_config' => [],
        ];

        foreach (ObjectType::cases() as $type) {
            $values["wpm_{$type->value}_fields_config"] = [];
        }

        $this->readFilterValues = new ReadFilterValues($hookCallbacks, $values);
    }

    /**
     * adds the filters that `readIn()` needs
     */
    public function addHooks(): void
    {
        $this->readFilterValues->addHooks();
    }

    public function isActive(): bool
    {
        return $this->functions->has('wpm_get_languages');
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromEntries(
            self::LOCALE_KEY,
            $this->functions->call('wpm_get_languages'),
        );
    }

    /**
     * a missing translation is the text of the default language,
     * unless the settings of WP Multilang leave it empty
     */
    public function textIn(Locale $locale, string $text): string
    {
        if (!(bool) $this->functions->call('wpm_is_ml_string', $text)) {
            return $text;
        }

        $texts = $this->functions->call('wpm_string_to_ml_array', $text);
        // as the key of an array, a code of digits alone is an integer;
        // `null`, for no language, becomes an empty code, which has no text
        $translation = self::textAt(
            $texts,
            (string) $this->language($locale),
        );

        if (
            $translation !== ''
            || get_option('wpm_show_untranslated_strings', 'yes') !== 'yes'
        ) {
            return $translation;
        }

        return self::textAt(
            $texts,
            $this->functions->call('wpm_get_default_language'),
        );
    }

    /**
     * the read gets the objects as stored,
     * whose texts `textIn()` then takes in the locale
     */
    public function readIn(
        Locale $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        return $this->readFilterValues->during($read);
    }

    /**
     * the language whose texts serve the locale, or null for a locale
     * that WP Multilang does not show the site in
     */
    private function language(Locale $locale): int|string|null
    {
        $locales = LocaleNames::localesFromEntries(
            self::LOCALE_KEY,
            $this->functions->call('wpm_get_languages'),
        );

        return (new LocaleMatcher($locales))->bestMatchKey($locale);
    }

    /**
     * the text of the language, or an empty one where there is none
     */
    private static function textAt(mixed $texts, mixed $language): string
    {
        $text = is_array($texts) && is_string($language)
            ? $texts[$language] ?? null
            : null;

        return is_string($text) ? $text : '';
    }
}
