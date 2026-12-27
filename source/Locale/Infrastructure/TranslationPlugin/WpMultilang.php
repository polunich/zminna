<?php

declare(strict_types=1);

namespace Polunich\Zminna\Locale\Infrastructure\TranslationPlugin;

use Polunich\Zminna\Locale\Application\TranslationPlugin\TranslationPlugin;
use Polunich\Zminna\Locale\Domain\Code;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginFunctions;
use Polunich\Zminna\Locale\Infrastructure\PluginFunction\PluginLocales;

/**
 * WP Multilang, which sets the locale of WordPress
 * to the `translation` of the language of the request,
 * so that WordPress gives the locale of the page;
 * its locales are those of the enabled languages of `wpm_get_languages()`,
 * each named by its `translation`, a locale code
 *
 * @internal
 */
final readonly class WpMultilang implements TranslationPlugin
{
    public function __construct(private PluginFunctions $functions) {}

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
}
