<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\ObjectTranslation\ObjectReadTranslationPlugin;
use Polunich\Zminna\Locale\Application\TranslationPlugin\MultilingualTextTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;
use Polunich\Zminna\Shared\Application\HookCallbacks;
use Polunich\Zminna\Shared\Domain\ObjectType;

/**
 * WP Multilang, which sets the locale of WordPress
 * to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the enabled languages of `wpm_get_languages()`,
 * each named by its `translation`, a locale code.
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

    public function pageLocaleCode(): ?Code
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromEntries(
            'translation',
            $this->functions->call('wpm_get_languages'),
        );
    }

    /**
     * a missing translation is the text of the default language,
     * unless the settings of WP Multilang leave it empty
     */
    public function textIn(Code $locale, string $text): string
    {
        if (!(bool) $this->functions->call('wpm_is_ml_string', $text)) {
            return $text;
        }

        $texts = $this->functions->call('wpm_string_to_ml_array', $text);
        $translation = self::textAt($texts, $this->language($locale));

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
        Code $locale,
        ObjectType $type,
        \Closure $read,
    ): mixed {
        return $this->readFilterValues->during($read);
    }

    /**
     * the language of the locale, or null for a locale
     * that WP Multilang does not show the site in
     */
    private function language(Code $locale): ?string
    {
        $languages = $this->functions->call('wpm_get_languages');

        foreach (is_array($languages) ? $languages : [] as $language => $entry) {
            $name = is_array($entry) ? $entry['translation'] ?? null : null;

            if (Code::tryFrom($name)?->equals($locale) === true) {
                return (string) $language;
            }
        }

        return null;
    }

    private static function textAt(mixed $texts, mixed $language): string
    {
        $text = is_array($texts) && is_string($language)
            ? $texts[$language] ?? null
            : null;

        return is_string($text) ? $text : '';
    }
}
