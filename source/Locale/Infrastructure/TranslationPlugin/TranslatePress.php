<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\OutputTranslationPlugin;
use Polunich\Zminna\Locale\Domain\Locale;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * TranslatePress, which sets the locale of WordPress
 * to that of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the published languages
 * of `trp_custom_language_switcher()`,
 * whose codes are the names that WordPress gives the locales.
 *
 * TranslatePress also translates the text of the page in the output,
 * by its own translations and by machine translation.
 * its machine translation keeps the words that the filter
 * `trp_exclude_words_from_automatic_translation` gives, however many.
 * its own translations take a sentence with a value for another text
 * each time the value changes;
 * an element with the attribute `data-no-translation` keeps a tag from them
 *
 * @internal
 */
final readonly class TranslatePress implements OutputTranslationPlugin
{
    public function __construct(private PluginFunctions $functions) {}

    public function isActive(): bool
    {
        return $this->functions->has('trp_custom_language_switcher');
    }

    public function pageLocale(): ?Locale
    {
        return null;
    }

    public function locales(): ?array
    {
        return PluginLocales::fromEntries(
            'language_code',
            $this->functions->call('trp_custom_language_switcher'),
        );
    }

    public function preservedWordsFilter(): string
    {
        return 'trp_exclude_words_from_automatic_translation';
    }

    public function preservedWordsSwitch(): ?string
    {
        return null;
    }

    public function textsPreservedBeside(array $words, array $texts): array
    {
        return $texts;
    }
}
